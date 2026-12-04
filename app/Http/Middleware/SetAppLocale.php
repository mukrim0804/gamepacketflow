<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;
use Symfony\Component\HttpFoundation\Response;

class SetAppLocale
{
    public const SUPPORTED_LOCALES = ['id', 'en'];
    public const SESSION_KEY = 'app_locale';
    public const LEGACY_SESSION_KEY = 'locale';
    public const SHARED_COOKIE_KEY = 'mukrim_lang';
    public const SHARED_ROOT_DOMAIN = 'mukrim.my.id';
    public const COOKIE_MINUTES = 525600; // 1 year (365 * 24 * 60)

    public static function normalizeLocale(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = strtolower(trim($value));

        return in_array($normalized, self::SUPPORTED_LOCALES, true) ? $normalized : null;
    }

    public static function sharedCookieDomain(Request $request): ?string
    {
        $host = strtolower((string) $request->getHost());

        if ($host === self::SHARED_ROOT_DOMAIN || str_ends_with($host, '.'.self::SHARED_ROOT_DOMAIN)) {
            return '.'.self::SHARED_ROOT_DOMAIN;
        }

        return null;
    }

    public static function makeSharedCookie(Request $request, string $locale): SymfonyCookie
    {
        $validLocale = self::normalizeLocale($locale) ?? 'id';

        return cookie(
            self::SHARED_COOKIE_KEY,
            $validLocale,
            self::COOKIE_MINUTES,
            '/',
            self::sharedCookieDomain($request),
            $request->isSecure(),
            false,
            false,
            'lax'
        );
    }

    public static function persistLocale(Request $request, string $locale): string
    {
        $validLocale = self::normalizeLocale($locale) ?? 'id';

        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $validLocale);
            $request->session()->put(self::LEGACY_SESSION_KEY, $validLocale);
        }

        Cookie::queue(self::makeSharedCookie($request, $validLocale));

        return $validLocale;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $queryLocale = self::normalizeLocale((string) $request->query('lang', ''));

        if ($queryLocale !== null) {
            $locale = self::persistLocale($request, $queryLocale);
        } else {
            $sharedCookieLocale = self::normalizeLocale((string) $request->cookie(self::SHARED_COOKIE_KEY, ''));

            if ($sharedCookieLocale !== null) {
                $locale = $sharedCookieLocale;
            } elseif ($request->hasSession()) {
                $sessionLocale = self::normalizeLocale((string) $request->session()->get(self::SESSION_KEY, ''))
                    ?? self::normalizeLocale((string) $request->session()->get(self::LEGACY_SESSION_KEY, ''));
                $locale = $sessionLocale ?? 'id';
            } else {
                $locale = 'id';
            }

            if ($request->hasSession()) {
                $request->session()->put(self::SESSION_KEY, $locale);
                $request->session()->put(self::LEGACY_SESSION_KEY, $locale);
            }
        }

        App::setLocale($locale);

        return $next($request);
    }
}
