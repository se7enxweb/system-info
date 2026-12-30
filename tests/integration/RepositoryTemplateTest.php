<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\Integration\SystemInfo;

use Ibexa\Bundle\SystemInfo\SystemInfo\Value\RepositoryMetrics;
use Ibexa\Bundle\SystemInfo\SystemInfo\Value\RepositorySystemInfo;
use Ibexa\Contracts\Test\Core\IbexaKernelTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use Twig\Environment;

#[CoversNothing]
final class RepositoryTemplateTest extends IbexaKernelTestCase
{
    public function testSqlDatabase(): void
    {
        $page = $this->render(['type' => 'mysql', 'host' => 'db.example', 'username' => 'editor']);

        self::assertStringContainsString('db.example', $page);
        self::assertStringContainsString('editor', $page);
        self::assertStringNotContainsString('Server version', $page);
    }

    public function testMongoDb(): void
    {
        $page = $this->render([
            'type' => 'mongodb',
            'host' => '',
            'username' => '',
            'serverVersion' => '8.0.4',
            'lowestServerVersion' => '5.0',
            'transactionTimeLimit' => null,
        ]);

        self::assertStringContainsString('mongodb', $page);
        self::assertStringContainsString('site_database', $page);
        self::assertStringContainsString('8.0.4 (5.0 or later is needed)', $page);
        self::assertStringNotContainsString('Host', $page);
        self::assertStringNotContainsString('Username', $page);
    }

    /**
     * @param array<string, string|null> $database
     */
    private function render(array $database): string
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig->render('@IbexaSystemInfo/themes/admin/system_info/repository.html.twig', [
            'info' => new RepositorySystemInfo($database + [
                'name' => 'site_database',
                'repositoryMetrics' => new RepositoryMetrics([
                    'publishedCount' => 1,
                    'usersCount' => 1,
                    'draftsCount' => 1,
                    'versionsCount' => 1,
                    'contentTypesCount' => 1,
                ]),
            ]),
        ]);
    }
}
