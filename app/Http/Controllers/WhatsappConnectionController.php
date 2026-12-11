<?php

namespace App\Http\Controllers;

use App\Http\Resources\WhatsappConnectionResource;
use App\Models\WhatsappConnection;
use App\Services\Waha\WahaClient;
use App\Services\Waha\WahaException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * The parents link their WhatsApp: create a connection, scan its QR code, unlink it, delete it.
 * Each connection is a session on the WAHA server; its status is asked of WAHA on every read.
 */
class WhatsappConnectionController extends Controller
{
    public function __construct(private readonly WahaClient $waha) {}

    public function index(): AnonymousResourceCollection
    {
        $connections = WhatsappConnection::query()->oldest()->get()->each(fn ($c) => $this->refresh($c));

        return WhatsappConnectionResource::collection($connections);
    }

    public function store(Request $request): JsonResponse
    {
        $name = $request->validate(['name' => ['required', 'string', 'max:80']])['name'];
        $session = 'festa-'.Str::lower(Str::random(10));

        $info = $this->waha->createSession($session);

        $connection = WhatsappConnection::create(['name' => trim($name), 'session' => $session]);
        $connection->syncFrom($info + ['status' => 'STARTING']);

        return (new WhatsappConnectionResource($connection))->response()->setStatusCode(201);
    }

    public function show(WhatsappConnection $connection): WhatsappConnectionResource
    {
        return new WhatsappConnectionResource($this->refresh($connection));
    }

    /**
     * The QR code to scan, while the session is waiting for one.
     */
    public function qr(WhatsappConnection $connection): JsonResponse
    {
        $this->refresh($connection, strict: true);
        if ($connection->status !== 'SCAN_QR_CODE') {
            return response()->json(['message' => 'Essa conexão não está aguardando QR Code agora.', 'status' => $connection->status], 409);
        }

        return response()->json(['data' => ['image' => $this->waha->qr($connection->session)]]);
    }

    /**
     * Starts the session again, so it shows a new QR code (or reconnects on its own).
     */
    public function connect(WhatsappConnection $connection): WhatsappConnectionResource
    {
        try {
            $this->waha->start($connection->session);
        } catch (WahaException $e) {
            // 422: already started. 404: deleted on the WAHA side, so create it again by the same name
            if ($e->getCode() === 404) {
                $this->waha->createSession($connection->session);
            } elseif ($e->getCode() !== 422) {
                throw $e;
            }
        }

        return new WhatsappConnectionResource($this->refresh($connection));
    }

    /**
     * Unlinks the phone. The connection stays, ready to be linked again.
     */
    public function disconnect(WhatsappConnection $connection): WhatsappConnectionResource
    {
        $this->waha->logout($connection->session);

        return new WhatsappConnectionResource($this->refresh($connection));
    }

    /**
     * Removes the session from WAHA and the connection from the panel. Messages already sent
     * stay in the history.
     */
    public function destroy(WhatsappConnection $connection): Response
    {
        $this->waha->delete($connection->session);
        $connection->delete();

        return response()->noContent();
    }

    private function refresh(WhatsappConnection $connection, bool $strict = false): WhatsappConnection
    {
        try {
            $connection->syncFrom($this->waha->session($connection->session));
        } catch (WahaException $e) {
            if ($strict) {
                throw $e;
            }
            $connection->unreachable = true;
        }

        return $connection;
    }
}
