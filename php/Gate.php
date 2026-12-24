<?php

declare(strict_types=1);

namespace Pages;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\Contracts\HasAbilities;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionRepository;
use Throwable;

/**
 * While somebody signed in to the panel still has to agree to a page, their servers stay closed and nothing can be changed. Reading the list and the
 * account, agreeing and signing out go on. Administrators are never held, and keys for programs are not sessions: they go on as before.
 */
final class Gate
{
    public function handle(Request $request, Closure $next): mixed
    {
        return $this->held($request)
            ? new JsonResponse(['errors' => [['code' => 'PagesAgreementRequired', 'status' => '403', 'detail' => Words::say('gate.held', Words::from($request))]]], 403)
            : $next($request);
    }

    /**
     * The panel asks this person for a second factor first and keeps everything but the account closed until then. Asking for agreement as well
     * would leave no way out: agreeing is closed by the panel, setting up the factor by us.
     */
    public static function secondFactorFirst(User $user): bool
    {
        return ! $user->use_totp && (int) config('pterodactyl.auth.2fa_required') === RequireTwoFactorAuthentication::LEVEL_ALL;
    }

    private function held(Request $request): bool
    {
        $user = $request->user();
        if ($user === null || $user->root_admin || self::secondFactorFirst($user) || $request->is('api/client/extensions/pages/*') || ($request->isMethodSafe() && ! $request->is('api/client/servers/*'))) {
            return false;
        }
        $token = $user->currentAccessToken();
        if ($token instanceof HasAbilities && ! $token instanceof TransientToken) {
            return false;
        }

        // A fault of ours must never close the panel.
        try {
            return app(ExtensionRepository::class)->enabled()->has('pages') && Pages::waiting($user) !== [];
        } catch (Throwable $trouble) {
            report($trouble);

            return false;
        }
    }
}
