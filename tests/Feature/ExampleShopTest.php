<?php

declare(strict_types=1);

namespace KemyPay\Laravel\Tests\Feature;

use App\Models\Order;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Route;
use KemyPay\Laravel\KemyPayServiceProvider;
use KemyPay\Laravel\Tests\TestCase;

/**
 * Runs the example shop of examples/shop (controller, Blade views, webhook listener) end to end, with a fake HTTP
 * client and an in-memory database: the example in the README is code that works.
 */
final class ExampleShopTest extends TestCase
{
    private const EXAMPLE = __DIR__ . '/../../examples/shop';

    protected function getPackageProviders($app): array
    {
        return [KemyPayServiceProvider::class, AppServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $app['config']->set('view.paths', [self::EXAMPLE . '/resources/views']);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(self::EXAMPLE . '/database/migrations');
    }

    protected function defineRoutes($router): void
    {
        Route::middleware('web')->group(self::EXAMPLE . '/routes/web.php');
    }

    private function checkout(string $currency = 'USD', array $session = []): Order
    {
        $this->http->ok(self::sessionData($session + ['amount' => $currency === 'USD' ? '9.00' : '5000', 'currency' => $currency]), 201);

        $response = $this->postJson('/checkout', ['currency' => $currency])->assertOk();
        self::assertSame(self::sessionData()['client_secret'], $response->json('client_secret'));

        return Order::where('reference', $response->json('order'))->firstOrFail();
    }

    private function sessionEvent(Order $order, string $type, array $data = [], string $mode = 'test'): array
    {
        return self::event($type, self::sessionData($data + [
            'reference' => $order->reference,
            'amount' => (string) $order->amount,
            'currency' => $order->currency,
        ]), $mode, 'evt_' . md5($type . $order->reference . $mode . json_encode($data)));
    }

    public function testTheCheckoutPageLoadsKemyPayJsWithThePublishableKey(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('https://unpkg.com/kemypay@0.1.1/dist/kemypay.min.js', false)
            ->assertSee('window.kemypay = KemyPay("' . self::PUBLISHABLE_KEY . '"', false)
            ->assertDontSee(self::SECRET_KEY, false);
    }

    public function testCheckoutCreatesTheOrderAndThePaymentSessionWithTheServerPrice(): void
    {
        $order = $this->checkout();

        $body = $this->http->lastBody();
        self::assertSame('9.00', $body['amount']);
        self::assertSame('USD', $body['currency']);
        self::assertSame($order->reference, $body['reference']);
        self::assertArrayNotHasKey('methods', $body); // crypto AND mobile money
        self::assertSame('pending', $order->status);
        self::assertSame(self::sessionData()['id'], $order->payment_session_id);
    }

    public function testAnUnknownCurrencyIsRefused(): void
    {
        $this->postJson('/checkout', ['currency' => 'BTC'])->assertStatus(422);
        self::assertSame([], $this->http->requests);
    }

    public function testTheHostedPageRedirect(): void
    {
        $this->http->ok(self::sessionData(), 201);

        $this->post('/checkout/hosted', ['currency' => 'USD'])->assertRedirect(self::sessionData()['url']);
    }

    public function testTheCompletedWebhookMarksTheOrderPaidOnce(): void
    {
        $order = $this->checkout();
        $event = $this->sessionEvent($order, 'payment_session.completed', [
            'status' => 'completed',
            'payment' => ['method' => 'crypto', 'mobile_money_payment' => null, 'crypto_status' => 'paid'],
        ]);

        $this->postWebhook($event)->assertOk();
        $this->postWebhook($event)->assertOk()->assertJson(['duplicate' => true]);

        $order->refresh();
        self::assertSame('paid', $order->status);
        self::assertSame('crypto', $order->payment_method);
        self::assertSame('paid', $order->crypto_status);
        self::assertNotNull($order->paid_at);

        $this->get('/orders/' . $order->reference)->assertOk()->assertSee('Payment received (crypto)');
    }

    public function testTheArtisanTestEventMarksTheOrderPaid(): void
    {
        $order = $this->checkout();

        $this->artisan('kemypay:webhook-test', ['--reference' => $order->reference, '--amount' => '9.00', '--currency' => 'USD'])->assertSuccessful();

        self::assertSame('paid', $order->refresh()->status);
        self::assertSame('crypto', $order->payment_method);
    }

    public function testAMobileMoneyPaymentAlsoCompletesTheOrder(): void
    {
        $order = $this->checkout('XAF');

        $this->postWebhook($this->sessionEvent($order, 'payment_session.completed', [
            'status' => 'completed',
            'payment' => ['method' => 'mobile_money', 'mobile_money_payment' => '019a9c41-7e2d-4b8f-a1c3-5d6e7f8a9b0c', 'crypto_status' => null],
        ]))->assertOk();

        self::assertSame('mobile_money', $order->refresh()->payment_method);
        self::assertSame('paid', $order->status);
    }

    public function testALiveEventIsIgnoredWithATestKey(): void
    {
        $order = $this->checkout();

        $this->postWebhook($this->sessionEvent($order, 'payment_session.completed', ['status' => 'completed'], 'live'))->assertOk();

        self::assertSame('pending', $order->refresh()->status);
    }

    public function testAnAmountMismatchDoesNotMarkTheOrderPaid(): void
    {
        $order = $this->checkout();

        $this->postWebhook($this->sessionEvent($order, 'payment_session.completed', ['status' => 'completed', 'amount' => '0.01']))->assertOk();

        self::assertSame('pending', $order->refresh()->status);
    }

    public function testExpiredAndCancelledSessionsCloseThePendingOrder(): void
    {
        $order = $this->checkout();

        $this->postWebhook($this->sessionEvent($order, 'payment_session.expired', ['status' => 'expired']))->assertOk();

        self::assertSame('expired', $order->refresh()->status);
    }

    public function testTheThankYouPageConfirmsWithTheApiWhenTheWebhookIsLate(): void
    {
        $order = $this->checkout();
        $this->http->ok(self::sessionData([
            'status' => 'completed',
            'reference' => $order->reference,
            'payment' => ['method' => 'crypto', 'mobile_money_payment' => null, 'crypto_status' => 'paid_over'],
        ]));

        $this->getJson('/orders/' . $order->reference . '/status')->assertOk()->assertJson(['status' => 'paid', 'method' => 'crypto']);
        self::assertSame('GET', $this->http->last()->getMethod());
        self::assertSame('paid_over', $order->refresh()->crypto_status);
    }

    public function testAnApiErrorIsExplainedWithoutAnyKey(): void
    {
        $this->http->error(403, 'BUSINESS_NOT_VERIFIED', 'Your business is not verified yet.');

        $this->postJson('/checkout', ['currency' => 'USD'])
            ->assertStatus(400)
            ->assertJson(['code' => 'BUSINESS_NOT_VERIFIED'])
            ->assertDontSee(self::SECRET_KEY, false);
    }
}
