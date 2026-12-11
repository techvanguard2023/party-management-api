<?php

namespace App\Services\Waha;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * The WAHA server could not be reached or refused a call. The message is shown to the parents.
 */
class WahaException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 502);
    }
}
