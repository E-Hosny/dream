<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use Illuminate\Support\Facades\Log;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $locale = app()->getLocale();
        $sessionLocale = session('locale');
        
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'notification_email' => $request->user()->notification_email,
                    'family_id' => $request->user()->family_id,
                    'family_notification_email' => $request->user()->familyNotificationEmail(),
                    'effective_notification_email' => $request->user()->effective_notification_email,
                    'roles' => $request->user()->getRoleNames(),
                    'permissions' => $request->user()->getPermissionNames(),
                ] : null,
            ],
            'locale' => $locale,
            'language' => __('app.language'),
            'available_locales' => config('app.available_locales'),
            'csrfToken' => csrf_token(),
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ];
    }
}
