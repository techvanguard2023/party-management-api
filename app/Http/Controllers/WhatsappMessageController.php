<?php

namespace App\Http\Controllers;

use App\Enums\WhatsappMessageKind;
use App\Enums\WhatsappMessageStatus;
use App\Http\Resources\WhatsappMessageResource;
use App\Jobs\SendWhatsappMessage;
use App\Models\Rsvp;
use App\Models\WhatsappConnection;
use App\Models\WhatsappMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Messages to the guests, sent in the background from a linked WhatsApp, and their status.
 */
class WhatsappMessageController extends Controller
{
    private const MAX_PDF_BYTES = 5 * 1024 * 1024;

    /**
     * The send history, newest first.
     */
    public function index(): AnonymousResourceCollection
    {
        return WhatsappMessageResource::collection(
            WhatsappMessage::query()->with('connection')->latest()->latest('id')->limit(1000)->get(),
        );
    }

    /**
     * Queues messages for some guests. The panel writes each text (and draws each pass PDF);
     * the number always comes from the guest's answer, never from the request.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'connectionId' => ['required', 'integer', Rule::exists('whatsapp_connections', 'id')],
            'kind' => ['required', Rule::enum(WhatsappMessageKind::class)],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.rsvpId' => ['required', 'string', 'distinct', Rule::exists('rsvps', 'id')],
            'items.*.text' => ['required', 'string', 'max:4000'],
            'items.*.pdf' => [Rule::requiredIf($request->input('kind') === WhatsappMessageKind::Pass->value), 'nullable', 'string'],
        ], [
            'connectionId.exists' => 'Essa conexão do WhatsApp não existe mais.',
            'items.*.pdf.required' => 'Falta o PDF do passe.',
        ]);

        $connection = WhatsappConnection::findOrFail($data['connectionId']);
        if (! $connection->isWorking()) {
            throw ValidationException::withMessages(['connectionId' => "O WhatsApp \"{$connection->name}\" não está conectado. Conecte-o antes de enviar."]);
        }

        $kind = WhatsappMessageKind::from($data['kind']);
        $rsvps = Rsvp::query()->whereIn('id', collect($data['items'])->pluck('rsvpId'))->get()->keyBy('id');
        $pdfs = $kind === WhatsappMessageKind::Pass ? $this->decodePdfs($data['items']) : [];

        foreach ($data['items'] as $i => $item) {
            if (self::phoneDigits((string) $rsvps[$item['rsvpId']]->phone) === null) {
                throw ValidationException::withMessages(["items.{$i}.rsvpId" => "{$rsvps[$item['rsvpId']]->guest_name} não tem um telefone válido."]);
            }
        }

        $messages = DB::transaction(fn () => collect($data['items'])->map(function (array $item, int $i) use ($connection, $kind, $rsvps, $pdfs) {
            $rsvp = $rsvps[$item['rsvpId']];
            $message = WhatsappMessage::create([
                'whatsapp_connection_id' => $connection->id,
                'rsvp_id' => $rsvp->id,
                'kind' => $kind,
                'recipient_name' => $rsvp->guest_name,
                'phone' => self::phoneDigits((string) $rsvp->phone),
                'body' => trim($item['text']),
                'status' => WhatsappMessageStatus::Queued,
            ]);

            if (isset($pdfs[$i])) {
                $path = "whatsapp/{$message->id}.pdf";
                Storage::disk('local')->put($path, $pdfs[$i]);
                $message->update(['attachment_path' => $path]);
            }

            return $message;
        }));

        $messages->each(fn (WhatsappMessage $message) => SendWhatsappMessage::schedule($message));

        return WhatsappMessageResource::collection($messages->each->load('connection'))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Sends a failed message again, from the same number unless the panel picks another.
     */
    public function retry(Request $request, WhatsappMessage $message): WhatsappMessageResource
    {
        $connectionId = $request->validate([
            'connectionId' => ['nullable', 'integer', Rule::exists('whatsapp_connections', 'id')],
        ])['connectionId'] ?? $message->whatsapp_connection_id;

        if ($message->status !== WhatsappMessageStatus::Failed) {
            throw ValidationException::withMessages(['message' => 'Só mensagens com erro podem ser reenviadas.']);
        }

        $connection = $connectionId ? WhatsappConnection::find($connectionId) : null;
        if (! $connection?->isWorking()) {
            throw ValidationException::withMessages(['connectionId' => 'Conecte um WhatsApp antes de reenviar.']);
        }

        $message->update([
            'whatsapp_connection_id' => $connection->id,
            'status' => WhatsappMessageStatus::Queued,
            'error' => null,
        ]);
        SendWhatsappMessage::schedule($message);

        return new WhatsappMessageResource($message->load('connection'));
    }

    /**
     * Removes a message from the history. One still in the queue is not sent.
     */
    public function destroy(WhatsappMessage $message): Response
    {
        // A send that died halfway stays "sending"; after a few minutes it can be cleared
        if ($message->status === WhatsappMessageStatus::Sending && $message->updated_at?->gt(now()->subMinutes(5))) {
            throw ValidationException::withMessages(['message' => 'Essa mensagem está sendo enviada agora. Tente em alguns segundos.']);
        }

        $message->delete();

        return response()->noContent();
    }

    /**
     * Brazilian numbers without the country code get it; anything else keeps its own.
     */
    public static function phoneDigits(string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', $phone);
        $digits = preg_replace('/^00/', '', $digits);
        if (strlen($digits) === 10 || strlen($digits) === 11) {
            $digits = "55{$digits}";
        }

        return strlen($digits) >= 11 && strlen($digits) <= 15 ? $digits : null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, string>
     */
    private function decodePdfs(array $items): array
    {
        $pdfs = [];
        foreach ($items as $i => $item) {
            $encoded = preg_replace('/^data:application\/pdf;[^,]*,/', '', (string) $item['pdf']);
            $pdf = base64_decode($encoded, true);
            if ($pdf === false || ! str_starts_with($pdf, '%PDF') || strlen($pdf) > self::MAX_PDF_BYTES) {
                throw ValidationException::withMessages(["items.{$i}.pdf" => 'O PDF do passe veio inválido ou grande demais.']);
            }
            $pdfs[$i] = $pdf;
        }

        return $pdfs;
    }
}
