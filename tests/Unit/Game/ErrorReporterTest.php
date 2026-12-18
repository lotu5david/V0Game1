<?php

declare(strict_types=1);

namespace App\Tests\Unit\Game;

use App\Game\Core\ErrorReporter;
use App\Game\Core\Singleton;
use App\Runtime\RuntimeContext;
use PHPUnit\Framework\TestCase;

final class ErrorReporterTest extends TestCase
{
    public function testSimplifiedChineseErrorPageIsLocalized(): void
    {
        $html = $this->renderErrorPage('zh');

        self::assertStringContainsString('<html lang="zh-CN">', $html);
        self::assertStringContainsString('发生错误', $html);
        self::assertStringContainsString('返回首页', $html);
        self::assertStringNotContainsString('Ein Fehler ist aufgetreten', $html);
        self::assertStringNotContainsString('This error has been reported', $html);
    }

    public function testTraditionalChineseErrorPageIsLocalized(): void
    {
        $html = $this->renderErrorPage('tw');

        self::assertStringContainsString('<html lang="zh-TW">', $html);
        self::assertStringContainsString('發生錯誤', $html);
        self::assertStringContainsString('返回首頁', $html);
    }

    public function testOtherLocalesKeepTheExistingBilingualErrorPage(): void
    {
        $html = $this->renderErrorPage('en');

        self::assertStringContainsString('Ein Fehler ist aufgetreten', $html);
        self::assertStringContainsString('This error has been reported', $html);
        self::assertStringContainsString('Zurück zur Startseite', $html);
    }

    private function renderErrorPage(string $language): string
    {
        $state = new Singleton(new RuntimeContext(sys_get_temp_dir()));
        $state->runtime->start('INGAME', ['HTTP_HOST' => 'example.test', 'REQUEST_URI' => '/game']);
        $state->USER = ['id' => 1, 'lang' => $language];

        $reporter = (new \ReflectionClass(ErrorReporter::class))->newInstanceWithoutConstructor();
        $stateProperty = new \ReflectionProperty(ErrorReporter::class, 'state');
        $stateProperty->setValue($reporter, $state);
        $debugProperty = new \ReflectionProperty(ErrorReporter::class, 'debug');
        $debugProperty->setValue($reporter, false);

        $errorPage = new \ReflectionMethod(ErrorReporter::class, 'errorPage');
        return $errorPage->invoke($reporter, new \RuntimeException('test'), 'V0Game', 'test');
    }
}
