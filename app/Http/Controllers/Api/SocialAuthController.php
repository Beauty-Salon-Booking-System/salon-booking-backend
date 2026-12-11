<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class SocialAuthController extends Controller
{
    public function redirect(string $provider)
    {
        try {
            $driver = Socialite::driver($provider)->stateless();

            if ($provider === 'google') {
                $driver = $driver->with(['prompt' => 'select_account']);
            }

            $url = $driver->redirect()->getTargetUrl();

            return response()->json(['url' => $url]);
        } catch (Throwable $e) {
            Log::error("Social redirect failed ({$provider}): " . $e->getMessage());
            return response()->json([
                'message' => "Unable to start {$provider} sign in.",
            ], 500);
        }
    }

    public function callback(string $provider)
    {
        $frontendUrl = rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/');

        try {
            $socialUser = Socialite::driver($provider)->stateless()->user();

            $email = $socialUser->getEmail();
            $name = $socialUser->getName() ?: $socialUser->getNickname() ?: 'Salon User';

            // Provider did not share an email: ask the customer to enter one.
            if (! $email) {
                $pendingToken = Str::random(40);

                Cache::put("social_pending:{$pendingToken}", [
                    'provider'    => $provider,
                    'provider_id' => $socialUser->getId(),
                    'name'        => $name,
                ], now()->addMinutes(10));

                return redirect()->away("{$frontendUrl}/complete-email?token={$pendingToken}");
            }

            $user = DB::transaction(function () use ($email, $name) {
                $user = User::where('email', $email)->first();

                if (! $user) {
                    $user = User::create([
                        'full_name' => $name,
                        'email'     => $email,
                        'password'  => bcrypt(Str::random(24)),
                        'role'      => 'customer',
                    ]);
                }

                // Create the customer profile linked to the user (customers only)
                if ($user->role === 'customer') {
                    Customer::firstOrCreate(
                        ['user_id' => $user->user_id],
                        [
                            'full_name' => $name,
                            'email'     => $email,
                        ]
                    );
                }

                return $user;
            });

            $token = $user->createToken('auth_token')->plainTextToken;

            return redirect()->away("{$frontendUrl}/oauth/callback?token=" . urlencode($token));
        } catch (Throwable $e) {
            Log::error("Social callback failed ({$provider}): " . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return redirect()->away("{$frontendUrl}/login?error=oauth_failed");
        }
    }

    /**
     * Finish a social sign-up when the provider gave no email.
     * POST /api/auth/social/complete  { token, email }
     */
    public function complete(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('users', 'email')],
        ]);

        $key = "social_pending:{$data['token']}";
        $pending = Cache::get($key);

        if (! $pending) {
            return response()->json([
                'message' => 'Session expired. Please sign in again.',
                'code'    => 'SOCIAL_SESSION_EXPIRED',
            ], 422);
        }

        $user = DB::transaction(function () use ($data, $pending) {
            $user = User::create([
                'full_name' => $pending['name'],
                'email'     => $data['email'],
                'password'  => bcrypt(Str::random(24)),
                'role'      => 'customer',
            ]);

            Customer::create([
                'user_id'   => $user->user_id,
                'full_name' => $pending['name'],
                'email'     => $data['email'],
            ]);

            return $user;
        });

        Cache::forget($key);

        return response()->json([
            'data' => [
                'token' => $user->createToken('auth_token')->plainTextToken,
                'user'  => [
                    'user_id'   => $user->user_id,
                    'full_name' => $user->full_name,
                    'role'      => $user->role,
                ],
            ],
            'message' => 'Registered successfully',
        ], 201);
    }
}