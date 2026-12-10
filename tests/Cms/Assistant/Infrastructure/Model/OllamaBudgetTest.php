<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Model;

use Cms\Assistant\Infrastructure\Model\OllamaChatModel;
use PHPUnit\Framework\TestCase;

/**
 * A call to the provider must fit inside the proxy and PHP limits of the
 * hosting stack, or a slow answer ends as a 504 before the model gives up. The
 * assistant may call twice, once to repair the answer, so the two together
 * may still outlast those limits.
 */
final class OllamaBudgetTest extends TestCase
{
    public function testACallFitsInsideTheLimitsOfTheServer(): void
    {
        $root = \dirname(__DIR__, 5);
        $budget = OllamaChatModel::MAX_DURATION;

        self::assertLessThanOrEqual($this->nginxTimeout($root), $budget);
        self::assertLessThanOrEqual($this->apacheTimeout($root), $budget);
        self::assertLessThanOrEqual($this->phpTimeout($root), $budget);
    }

    private function nginxTimeout(string $root): int
    {
        $config = file_get_contents($root.'/docker/nginx/default.conf');
        self::assertIsString($config);
        self::assertSame(1, preg_match('/proxy_read_timeout\s+(\d+)s/', $config, $matches));

        return (int) $matches[1];
    }

    private function apacheTimeout(string $root): int
    {
        $config = file_get_contents($root.'/docker/apache/httpd.conf');
        self::assertIsString($config);
        self::assertSame(1, preg_match('/^\s*ProxyTimeout\s+(\d+)/m', $config, $matches));

        return (int) $matches[1];
    }

    private function phpTimeout(string $root): int
    {
        $config = parse_ini_file($root.'/docker/php/php.ini');
        self::assertIsArray($config);
        $limit = $config['max_execution_time'] ?? null;
        self::assertTrue(\is_int($limit) || \is_string($limit));

        return (int) $limit;
    }
}
