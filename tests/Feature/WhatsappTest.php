<?php

namespace Tests\Feature;

use App\Enums\WhatsappMessageStatus;
use App\Jobs\SendWhatsappMessage;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\WhatsappConnection;
use App\Models\WhatsappMessage;
use App\Services\Waha\WahaClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The parents link their WhatsApp through WAHA and send passes, reminders and nudges from it.
 */
class WhatsappTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.waha.url' => 'https://waha.test',
            'services.waha.api_key' => 'secret-key',
            'services.waha.webhook_secret' => 'hook-secret',
            'app.url' => 'https://api.test',
        ]);
        Storage::fake('local');
    }

    private function signIn(): void
    {
        Sanctum::actingAs(User::factory()->create());
    }

    private function working(): WhatsappConnection
    {
        return WhatsappConnection::create(['name' => 'Celular da mãe', 'session' => 'festa-abc', 'status' => 'WORKING']);
    }

    public function test_the_panel_needs_a_login(): void
    {
        $this->getJson('/api/v1/whatsapp/connections')->assertUnauthorized();
        $this->postJson('/api/v1/whatsapp/messages')->assertUnauthorized();
    }

    public function test_creating_a_connection_starts_a_waha_session_that_reports_back(): void
    {
        $this->signIn();
        Http::fake(['waha.test/api/sessions' => Http::response(['name' => 'x', 'status' => 'STARTING'], 201)]);

        $this->postJson('/api/v1/whatsapp/connections', ['name' => 'Celular do pai'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Celular do pai')
            ->assertJsonPath('data.status', 'STARTING');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://waha.test/api/sessions'
            && $request->hasHeader('X-Api-Key', 'secret-key')
            && $request['start'] === true
            && $request['config']['webhooks'][0]['url'] === 'https://api.test/api/v1/webhooks/waha'
            && $request['config']['webhooks'][0]['hmac']['key'] === 'hook-secret');
    }

    public function test_the_status_and_number_come_from_waha(): void
    {
        $this->signIn();
        $connection = $this->working();
        Http::fake(['waha.test/api/sessions/festa-abc' => Http::response([
            'status' => 'WORKING',
            'me' => ['id' => '5511988887777@c.us', 'pushName' => 'Mãe'],
        ])]);

        $this->getJson("/api/v1/whatsapp/connections/{$connection->id}")
            ->assertOk()
            ->assertJsonPath('data.phone', '5511988887777')
            ->assertJsonPath('data.pushName', 'Mãe');
    }

    public function test_an_unreachable_waha_still_lists_the_connections(): void
    {
        $this->signIn();
        $this->working();
        Http::fake(['*' => Http::response('down', 500)]);

        $this->getJson('/api/v1/whatsapp/connections')
            ->assertOk()
            ->assertJsonPath('data.0.unreachable', true)
            ->assertJsonPath('data.0.status', 'WORKING');
    }

    public function test_the_qr_code_is_shown_while_waiting_for_a_scan(): void
    {
        $this->signIn();
        $connection = $this->working();
        Http::fake([
            'waha.test/api/sessions/festa-abc' => Http::response(['status' => 'SCAN_QR_CODE']),
            'waha.test/api/festa-abc/auth/qr*' => Http::response(['mimetype' => 'image/png', 'data' => 'iVBOR']),
        ]);

        $this->getJson("/api/v1/whatsapp/connections/{$connection->id}/qr")
            ->assertOk()
            ->assertJsonPath('data.image', 'data:image/png;base64,iVBOR');
    }

    public function test_disconnecting_logs_out_and_deleting_removes_the_session(): void
    {
        $this->signIn();
        $connection = $this->working();
        Http::fake([
            'waha.test/api/sessions/festa-abc/logout' => Http::response([], 201),
            'waha.test/api/sessions/festa-abc/stop' => Http::response([], 201),
            'waha.test/api/sessions/festa-abc' => Http::sequence()->push(['status' => 'STOPPED'])->push([], 200),
        ]);

        $this->postJson("/api/v1/whatsapp/connections/{$connection->id}/disconnect")
            ->assertOk()
            ->assertJsonPath('data.status', 'STOPPED')
            ->assertJsonPath('data.phone', null);

        $this->deleteJson("/api/v1/whatsapp/connections/{$connection->id}")->assertNoContent();
        $this->assertModelMissing($connection);
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/api/sessions/festa-abc'));
    }

    public function test_messages_are_queued_a_few_seconds_apart_with_the_guests_own_number(): void
    {
        $this->signIn();
        Queue::fake();
        config(['services.waha.send_interval' => 10]);
        $connection = $this->working();
        $ana = Rsvp::factory()->create(['guest_name' => 'Ana', 'phone' => '(11) 98888-1122']);
        $bia = Rsvp::factory()->create(['guest_name' => 'Bia', 'phone' => '21 97777-0000']);

        $this->postJson('/api/v1/whatsapp/messages', [
            'connectionId' => $connection->id,
            'kind' => 'reminder',
            'items' => [
                ['rsvpId' => $ana->id, 'text' => 'Oi Ana!', 'phone' => '0000'],
                ['rsvpId' => $bia->id, 'text' => 'Oi Bia!'],
            ],
        ])->assertCreated()->assertJsonCount(2, 'data')->assertJsonPath('data.0.status', 'queued');

        $this->assertDatabaseHas('whatsapp_messages', ['rsvp_id' => $ana->id, 'phone' => '5511988881122', 'body' => 'Oi Ana!']);
        $this->assertDatabaseHas('whatsapp_messages', ['rsvp_id' => $bia->id, 'phone' => '5521977770000']);
        Queue::assertPushed(SendWhatsappMessage::class, 2);

        [$first, $second] = WhatsappMessage::query()->orderBy('scheduled_at')->get();
        $this->assertGreaterThanOrEqual(10, $first->scheduled_at->diffInSeconds($second->scheduled_at));
    }

    public function test_a_disconnected_whatsapp_cannot_send(): void
    {
        $this->signIn();
        $connection = WhatsappConnection::create(['name' => 'Pai', 'session' => 'festa-x', 'status' => 'SCAN_QR_CODE']);

        $this->postJson('/api/v1/whatsapp/messages', [
            'connectionId' => $connection->id,
            'kind' => 'confirm',
            'items' => [['rsvpId' => Rsvp::factory()->create()->id, 'text' => 'Oi']],
        ])->assertJsonValidationErrors('connectionId');
    }

    public function test_a_pass_must_carry_a_real_pdf(): void
    {
        $this->signIn();
        Queue::fake();
        $connection = $this->working();
        $rsvp = Rsvp::factory()->create();

        $send = fn (?string $pdf) => $this->postJson('/api/v1/whatsapp/messages', [
            'connectionId' => $connection->id,
            'kind' => 'pass',
            'items' => [['rsvpId' => $rsvp->id, 'text' => 'Seu passe', 'pdf' => $pdf]],
        ]);

        $send(null)->assertJsonValidationErrors('items.0.pdf');
        $send(base64_encode('not a pdf'))->assertJsonValidationErrors('items.0.pdf');
        $send('data:application/pdf;base64,'.base64_encode('%PDF-1.4 pass'))->assertCreated()->assertJsonPath('data.0.hasAttachment', true);

        Storage::disk('local')->assertExists('whatsapp/'.WhatsappMessage::first()->id.'.pdf');
    }

    public function test_the_job_sends_the_pdf_to_the_number_whatsapp_knows(): void
    {
        $connection = $this->working();
        $message = WhatsappMessage::create([
            'whatsapp_connection_id' => $connection->id,
            'kind' => 'pass',
            'recipient_name' => 'Família Silva',
            'phone' => '5511988881122',
            'body' => 'Seu passe!',
            'attachment_path' => 'whatsapp/p.pdf',
            'status' => 'queued',
        ]);
        Storage::disk('local')->put('whatsapp/p.pdf', '%PDF-1.4 pass');
        Http::fake([
            'waha.test/api/sessions/festa-abc' => Http::response(['status' => 'WORKING', 'me' => ['id' => '5511900000000@c.us']]),
            'waha.test/api/contacts/check-exists*' => Http::response(['numberExists' => true, 'chatId' => '551188881122@c.us']),
            'waha.test/api/sendFile' => Http::response(['id' => ['_serialized' => 'true_551188881122@c.us_3EB0ABC']], 201),
        ]);

        (new SendWhatsappMessage($message->id))->handle(app(WahaClient::class));

        $message->refresh();
        $this->assertSame(WhatsappMessageStatus::Sent, $message->status);
        $this->assertSame('3EB0ABC', $message->waha_message_id);
        $this->assertNotNull($message->sent_at);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://waha.test/api/sendFile'
            && $request['chatId'] === '551188881122@c.us'
            && $request['file']['filename'] === 'passe-vip-familia-silva.pdf'
            && base64_decode($request['file']['data']) === '%PDF-1.4 pass'
            && $request['caption'] === 'Seu passe!');
    }

    public function test_a_number_without_whatsapp_fails_with_its_reason_and_can_be_retried(): void
    {
        $this->signIn();
        Queue::fake();
        $connection = $this->working();
        $message = WhatsappMessage::create([
            'whatsapp_connection_id' => $connection->id,
            'kind' => 'reminder',
            'recipient_name' => 'Ana',
            'phone' => '5511988881122',
            'body' => 'Oi',
            'status' => 'queued',
        ]);
        Http::fake([
            'waha.test/api/sessions/festa-abc' => Http::response(['status' => 'WORKING']),
            'waha.test/api/contacts/check-exists*' => Http::response(['numberExists' => false]),
        ]);

        (new SendWhatsappMessage($message->id))->handle(app(WahaClient::class));

        $this->assertSame(WhatsappMessageStatus::Failed, $message->refresh()->status);
        $this->assertSame('Este número não tem WhatsApp.', $message->error);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'sendText'));

        $this->postJson("/api/v1/whatsapp/messages/{$message->id}/retry")
            ->assertOk()
            ->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.error', null);
        Queue::assertPushed(SendWhatsappMessage::class);
    }

    public function test_delivery_reports_move_the_status_forward_only_when_signed(): void
    {
        $message = WhatsappMessage::create([
            'whatsapp_connection_id' => $this->working()->id,
            'kind' => 'reminder',
            'recipient_name' => 'Ana',
            'phone' => '5511988881122',
            'body' => 'Oi',
            'status' => 'sent',
            'waha_message_id' => '3EB0ABC',
        ]);
        $report = fn (int $ack, string $secret = 'hook-secret') => $this->call(
            'POST',
            '/api/v1/webhooks/waha',
            server: ['HTTP_X_WEBHOOK_HMAC' => hash_hmac('sha512', $body = json_encode([
                'event' => 'message.ack',
                'session' => 'festa-abc',
                'payload' => ['id' => 'true_5511988881122@c.us_3EB0ABC', 'ack' => $ack],
            ]), $secret), 'CONTENT_TYPE' => 'application/json'],
            content: $body,
        );

        $report(3, 'wrong')->assertForbidden();
        $this->assertSame(WhatsappMessageStatus::Sent, $message->refresh()->status);

        $report(3)->assertNoContent();
        $this->assertSame(WhatsappMessageStatus::Read, $message->refresh()->status);
        $this->assertNotNull($message->delivered_at);

        $report(2)->assertNoContent();
        $this->assertSame(WhatsappMessageStatus::Read, $message->refresh()->status);
    }
}
