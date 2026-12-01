<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * TRUSTED_PROXIES n'est pas défini en test (ni dans .env versionné) : aucun proxy n'est de confiance,
 * donc un en-tête X-Forwarded-Host forgé ne doit pas se retrouver dans les URL absolues générées.
 */
final class ProxysDeConfianceTest extends WebTestCase
{
    public function testLesEnTetesXForwardedSontIgnoresSansProxyDeConfiance(): void
    {
        $client = self::createClient();

        $client->request('GET', '/admin', server: [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_X_FORWARDED_HOST' => 'site-pirate.example',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        self::assertResponseRedirects('http://localhost/login');
    }
}
