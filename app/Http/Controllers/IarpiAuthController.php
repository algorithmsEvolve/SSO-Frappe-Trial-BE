<?php

namespace App\Http\Controllers;

use App\Models\OAuthAccount;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class IarpiAuthController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        $state = Str::random(40);
        $payload = base64_encode(json_encode([
            'state' => $state,
            'ts' => time(),
        ]));
        $signature = hash_hmac('sha256', $payload, config('app.key'));
        $token = $payload . '.' . $signature;

        $query = http_build_query([
            'client_id' => config('services.iarpi.client_id'),
            'redirect_uri' => config('services.iarpi.redirect_uri'),
            'response_type' => 'code',
            'scope' => config('services.iarpi.scope', 'openid all'),
            'state' => $token,
        ]);

        return redirect()->away($this->iarpiUrl('/api/method/frappe.integrations.oauth2.authorize') . '?' . $query);
    }

    public function callback(Request $request): RedirectResponse
    {
        $frontendCallback = config('services.frontend.callback_url', 'http://localhost:5173/callback');

        if ($request->filled('error')) {
            return redirect()->away($frontendCallback . '?error=' . urlencode((string) $request->query('error')));
        }

        // Verify signed state token
        $token = $request->query('state');
        $parts = explode('.', (string) $token);

        if (count($parts) !== 2) {
            return redirect()->away($frontendCallback . '?error=invalid_state');
        }

        [$payload, $signature] = $parts;
        $expectedSignature = hash_hmac('sha256', $payload, config('app.key'));

        if (!hash_equals($expectedSignature, $signature)) {
            return redirect()->away($frontendCallback . '?error=invalid_state');
        }

        $data = json_decode(base64_decode($payload), true);

        if (!$data || !isset($data['ts'])) {
            return redirect()->away($frontendCallback . '?error=invalid_state');
        }

        if (time() - $data['ts'] > 600) {
            return redirect()->away($frontendCallback . '?error=state_expired');
        }

        $code = $request->query('code');
        if (!$code) {
            return redirect()->away($frontendCallback . '?error=missing_code');
        }

        try {
            $tokenData = $this->exchangeCodeForToken((string) $code);
            $profile = $this->fetchProfile((string) $tokenData['access_token']);
            $user = $this->upsertIarpiUser($profile, $tokenData);

            // Create signed auth token (no session dependency)
            $authToken = $this->createAuthToken($user);

        } catch (RuntimeException|ConnectionException $exception) {
            return redirect()->away($frontendCallback . '?error=' . urlencode($exception->getMessage()));
        }

        return redirect()->away($frontendCallback . '?login=success&token=' . urlencode($authToken));
    }

    public function me(Request $request): JsonResponse
    {
        $authToken = $this->extractAuthToken($request);

        if (!$authToken) {
            return response()->json(['user' => null], 401);
        }

        $tokenData = $this->verifyAuthToken($authToken);

        if (!$tokenData) {
            return response()->json(['user' => null], 401);
        }

        $user = User::find($tokenData['user_id']);

        if (!$user) {
            return response()->json(['user' => null], 401);
        }

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'signup_source' => $user->signup_source,
                'avatar_url' => $user->avatar_url,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        return response()->json(['message' => 'Logged out']);
    }

    /**
     * Create a signed auth token containing user ID + expiry.
     */
    private function createAuthToken(User $user): string
    {
        $payload = base64_encode(json_encode([
            'user_id' => $user->id,
            'email' => $user->email,
            'ts' => time(),
        ]));
        $signature = hash_hmac('sha256', $payload, config('app.key'));

        return $payload . '.' . $signature;
    }

    /**
     * Verify and decode a signed auth token.
     * Returns token data array or null if invalid/expired.
     */
    private function verifyAuthToken(string $token): ?array
    {
        $parts = explode('.', $token);

        if (count($parts) !== 2) {
            return null;
        }

        [$payload, $signature] = $parts;
        $expectedSignature = hash_hmac('sha256', $payload, config('app.key'));

        if (!hash_equals($expectedSignature, $signature)) {
            return null;
        }

        $data = json_decode(base64_decode($payload), true);

        if (!$data || !isset($data['user_id']) || !isset($data['ts'])) {
            return null;
        }

        // Token expires after 7 days
        if (time() - $data['ts'] > 7 * 24 * 3600) {
            return null;
        }

        return $data;
    }

    /**
     * Extract auth token from request (Authorization header or query param).
     */
    private function extractAuthToken(Request $request): ?string
    {
        // Try Authorization header first
        $bearer = $request->bearerToken();
        if ($bearer) {
            return $bearer;
        }

        // Fallback to query param (for initial login redirect)
        return $request->query('token');
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ConnectionException
     */
    private function exchangeCodeForToken(string $code): array
    {
        $response = Http::asForm()
            ->acceptJson()
            ->post($this->iarpiUrl('/api/method/frappe.integrations.oauth2.get_token'), [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => config('services.iarpi.redirect_uri'),
                'client_id' => config('services.iarpi.client_id'),
                'client_secret' => config('services.iarpi.client_secret'),
            ]);

        if (!$response->successful()) {
            throw new RuntimeException('token_exchange_failed');
        }

        $token = $response->json();

        if (!is_array($token) || empty($token['access_token'])) {
            throw new RuntimeException('missing_access_token');
        }

        return $token;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ConnectionException
     */
    private function fetchProfile(string $accessToken): array
    {
        $response = Http::withToken($accessToken)
            ->acceptJson()
            ->get($this->iarpiUrl('/api/method/frappe.integrations.oauth2.openid_profile'));

        if (!$response->successful()) {
            throw new RuntimeException('profile_fetch_failed');
        }

        $profile = $response->json();

        if (!is_array($profile)) {
            throw new RuntimeException('invalid_profile_response');
        }

        return $profile;
    }

    /**
     * @param array<string, mixed> $profile
     * @param array<string, mixed> $token
     */
    private function upsertIarpiUser(array $profile, array $token): User
    {
        $email = strtolower((string) ($profile['email'] ?? ''));

        if ($email === '') {
            throw new RuntimeException('missing_profile_email');
        }

        $name = (string) ($profile['name'] ?? $profile['full_name'] ?? $profile['first_name'] ?? $email);
        $providerUserId = (string) ($profile['sub'] ?? $profile['email'] ?? $email);

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'signup_source' => 'iarpi',
                'avatar_url' => $profile['picture'] ?? $profile['avatar_url'] ?? null,
                'email_verified_at' => now(),
            ],
        );

        OAuthAccount::query()->updateOrCreate(
            [
                'provider' => 'iarpi',
                'provider_user_id' => $providerUserId,
            ],
            [
                'user_id' => $user->id,
                'provider_email' => $email,
                'access_token' => $token['access_token'] ?? null,
                'refresh_token' => $token['refresh_token'] ?? null,
                'token_expires_at' => isset($token['expires_in'])
                    ? Carbon::now()->addSeconds((int) $token['expires_in'])
                    : null,
                'profile' => $profile,
            ],
        );

        return $user;
    }

    private function iarpiUrl(string $path): string
    {
        return rtrim((string) config('services.iarpi.base_url'), '/') . $path;
    }
}
