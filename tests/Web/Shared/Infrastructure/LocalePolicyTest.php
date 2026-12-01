<?php

declare(strict_types=1);

namespace Web\Tests\Shared\Infrastructure;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The blog is written in Spanish: the site and the CMS answer in Spanish,
 * whatever language the browser asks for.
 */
final class LocalePolicyTest extends WebTestCase
{
    public function testTheSiteAnswersInSpanishWhateverTheBrowserAsks(): void
    {
        $client = self::createClient();

        $client->request('GET', 'http://www.blogautista.localhost/nowhere', server: ['HTTP_ACCEPT_LANGUAGE' => 'en-GB,en;q=0.9']);

        self::assertSame('es', $client->getRequest()->getLocale());
    }
}
