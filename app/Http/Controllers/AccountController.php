<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAccountRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    /**
     * The signed-in parent's account.
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present($request->user())]);
    }

    /**
     * Change the e-mail and, optionally, the password. A new password signs out every
     * other device; the one making the change stays signed in.
     */
    public function update(UpdateAccountRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->email = $request->validated('email');

        if ($request->filled('password')) {
            $user->password = $request->validated('password');
            $user->tokens()->whereKeyNot($user->currentAccessToken()->getKey())->delete();
        }

        $user->save();

        return response()->json(['data' => $this->present($user)]);
    }

    /**
     * @return array{name: string, email: string}
     */
    private function present($user): array
    {
        return ['name' => $user->name, 'email' => $user->email];
    }
}
