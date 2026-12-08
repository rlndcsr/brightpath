<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/v1/auth/register (local development only; US4, FR-040 to FR-053).
 *
 * Creates the account and its profile atomically, then signs the new user in without Remember Me.
 */
class RegisterController extends Controller
{
    public function __invoke(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $user = DB::transaction(function () use ($data): User {
                $user = User::create([
                    'email' => $data['email'],
                    'password' => $data['password'],
                ]);

                $user->profile()->create([
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'],
                ]);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // A concurrent registration won the race after validation: same outcome as a known duplicate,
            // and no database detail reaches the client (OD-3).
            throw ValidationException::withMessages([
                'email' => [RegisterRequest::DUPLICATE_EMAIL_MESSAGE],
            ]);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return response()->json([
            'message' => 'Your account has been created.',
            'data' => new UserResource($user->load('profile')),
        ], JsonResponse::HTTP_CREATED);
    }
}
