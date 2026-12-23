<?php

declare(strict_types=1);

namespace KemyPay\Laravel\Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use KemyPay\Exception\InvalidArgumentException;
use KemyPay\Laravel\Facades\KemyPay;
use KemyPay\Laravel\Tests\TestCase;

final class BladeDirectiveTest extends TestCase
{
    private function render(string $template): string
    {
        return Blade::render($template);
    }

    public function testRendersTheScriptAndAClientWithThePublishableKey(): void
    {
        $html = $this->render('@kemypayJs');

        self::assertSame(
            '<script src="https://unpkg.com/kemypay@0.1.1/dist/kemypay.min.js"></script>'
            . '<script>window.kemypay = KemyPay("pk_test_fake_51FakeKeyForTestsOnly0000");</script>',
            $html,
        );
    }

    public function testOptionsLocaleNonceAndGlobal(): void
    {
        $html = $this->render("@kemypayJs(['locale' => 'fr', 'nonce' => 'abc123', 'global' => 'kp'])");

        self::assertStringContainsString('<script src="https://unpkg.com/kemypay@0.1.1/dist/kemypay.min.js" nonce="abc123"></script>', $html);
        self::assertStringContainsString('<script nonce="abc123">window.kp = KemyPay("pk_test_fake_51FakeKeyForTestsOnly0000", {"locale":"fr"});</script>', $html);
    }

    public function testInitFalseRendersOnlyTheScriptTag(): void
    {
        self::assertSame('<script src="https://unpkg.com/kemypay@0.1.1/dist/kemypay.min.js"></script>', $this->render("@kemypayJs(['init' => false])"));
    }

    public function testIntegrityAndACustomApiBase(): void
    {
        config(['kemypay.js.integrity' => 'sha384-test', 'kemypay.api_base' => 'http://localhost:8080/v1/']);

        $html = $this->render('@kemypayJs');

        self::assertStringContainsString('integrity="sha384-test" crossorigin="anonymous"', $html);
        self::assertStringContainsString('{"apiBase":"http://localhost:8080/v1"}', $html);
    }

    public function testASecretKeyIsNeverSentToThePage(): void
    {
        config(['kemypay.publishable_key' => 'sk_test_fake_51FakeKeyForTestsOnly0000']);

        try {
            $this->render('@kemypayJs');
            self::fail('A secret key must be refused.');
        } catch (ViewException $e) {
            $previous = $e->getPrevious();
            self::assertInstanceOf(InvalidArgumentException::class, $previous);
            self::assertStringContainsString('Never send your secret key', $previous->getMessage());
            self::assertStringNotContainsString('sk_test_fake_51FakeKeyForTestsOnly0000', $previous->getMessage());
        }
    }

    public function testASecretKeyIsRefusedByPublishableKeyToo(): void
    {
        config(['kemypay.publishable_key' => ' sk_live_fake_51FakeKeyForTestsOnly0000 ']);

        $this->expectException(InvalidArgumentException::class);
        KemyPay::publishableKey();
    }

    public function testAMissingPublishableKeyGivesAClearError(): void
    {
        config(['kemypay.publishable_key' => null]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('KEMYPAY_PUBLISHABLE_KEY');
        KemyPay::publishableKey();
    }

    public function testOptionsAreEscapedForTheScriptContext(): void
    {
        $html = $this->render("@kemypayJs(['locale' => '</script><script>alert(1)</script>'])");

        self::assertStringNotContainsString('</script><script>alert(1)', $html);
        self::assertStringContainsString('\u003C/script\u003E', $html);
    }

    public function testInvalidOptionsAreRefused(): void
    {
        $this->expectException(ViewException::class);
        $this->render("@kemypayJs(['global' => 'window.evil()'])");
    }

    public function testUnknownOptionsAreRefused(): void
    {
        try {
            $this->render("@kemypayJs(['key' => 'sk_test_x'])");
            self::fail('Unknown options must be refused.');
        } catch (ViewException $e) {
            self::assertStringContainsString('unknown option', (string) $e->getPrevious()?->getMessage());
        }
    }

    public function testTheScriptUrlMustBeHttps(): void
    {
        config(['kemypay.js.url' => 'http://example.com/kemypay.js']);

        $this->expectException(ViewException::class);
        $this->render('@kemypayJs');
    }
}
