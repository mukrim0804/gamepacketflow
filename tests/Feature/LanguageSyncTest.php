<?php

namespace Tests\Feature;

use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class LanguageSyncTest extends TestCase
{
    public function test_defaults_to_indonesian_locale(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('<html lang="id" data-locale="id">', false);
        $response->assertSee('window.__PACKETFLOW_LOCALE__ = "id"', false);
        $this->assertSame('id', app()->getLocale());
    }

    public function test_query_param_sets_plain_mukrim_lang_cookie_and_session(): void
    {
        $response = $this->get('/?lang=en');

        $response->assertOk();
        $response->assertPlainCookie('mukrim_lang', 'en');
        $response->assertSessionHas('app_locale', 'en');
        $response->assertSee('<html lang="en" data-locale="en">', false);
        $response->assertSee('window.__PACKETFLOW_LOCALE__ = "en"', false);

        $cookie = $this->findResponseCookie($response, 'mukrim_lang');
        $this->assertNotNull($cookie);
        $this->assertSame('en', $cookie->getValue());
        $this->assertSame('/', $cookie->getPath());
        $this->assertFalse($cookie->isHttpOnly());
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));
        $this->assertNull($cookie->getDomain());
    }

    public function test_shared_unencrypted_cookie_overrides_local_session(): void
    {
        $response = $this
            ->withSession(['app_locale' => 'id', 'locale' => 'id'])
            ->withUnencryptedCookie('mukrim_lang', 'en')
            ->get('/');

        $response->assertOk();
        $response->assertSee('<html lang="en" data-locale="en">', false);
        $response->assertSee('window.__PACKETFLOW_LOCALE__ = "en"', false);
        $response->assertSessionHas('app_locale', 'en');
    }

    public function test_lang_switch_route_updates_locale_and_strips_stale_query_param(): void
    {
        $enResponse = $this
            ->from('http://localhost/?lang=id&tab=daily')
            ->get('/lang/en');

        $enResponse->assertRedirect('http://localhost/?tab=daily');
        $enResponse->assertPlainCookie('mukrim_lang', 'en');
        $enResponse->assertSessionHas('app_locale', 'en');

        $idResponse = $this
            ->from('http://localhost/play/PF-C001?lang=en')
            ->get('/lang/id');

        $idResponse->assertRedirect('http://localhost/play/PF-C001');
        $idResponse->assertPlainCookie('mukrim_lang', 'id');
        $idResponse->assertSessionHas('app_locale', 'id');
    }

    public function test_lang_switch_route_returns_json_when_requested(): void
    {
        $response = $this->getJson('/lang/en');

        $response->assertOk();
        $response->assertJson([
            'ok' => true,
            'locale' => 'en',
        ]);
        $response->assertPlainCookie('mukrim_lang', 'en');
        $response->assertSessionHas('app_locale', 'en');
    }

    public function test_cookie_uses_shared_root_domain_on_flow_mukrim_subdomain(): void
    {
        $response = $this->get('https://flow.mukrim.my.id/?lang=en');

        $response->assertOk();
        $response->assertPlainCookie('mukrim_lang', 'en');

        $cookie = $this->findResponseCookie($response, 'mukrim_lang');
        $this->assertNotNull($cookie);
        $this->assertSame('.mukrim.my.id', $cookie->getDomain());
        $this->assertSame('/', $cookie->getPath());
        $this->assertTrue($cookie->isSecure());
        $this->assertFalse($cookie->isHttpOnly());
        $this->assertSame('lax', strtolower((string) $cookie->getSameSite()));
        $this->assertGreaterThan(time() + 31500000, $cookie->getExpiresTime());

        $switchResponse = $this->getJson('https://flow.mukrim.my.id/lang/id');
        $switchResponse->assertOk();
        $switchResponse->assertPlainCookie('mukrim_lang', 'id');

        $switchCookie = $this->findResponseCookie($switchResponse, 'mukrim_lang');
        $this->assertNotNull($switchCookie);
        $this->assertSame('.mukrim.my.id', $switchCookie->getDomain());
    }

    private function findResponseCookie($response, string $name): ?Cookie
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $name) {
                return $cookie;
            }
        }

        return null;
    }
}
