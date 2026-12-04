<?php

namespace Tests\Feature;

use App\Http\Livewire\Front\Checkout;
use App\Mail\OrderSent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StorefrontCheckoutTest extends TestCase
{
    #[DataProvider('methods')]
    public function test_guest_can_complete_checkout_and_revisit_the_receipt(string $method): void
    {
        $this->withoutExceptionHandling();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        // These columns are present in the storefront's historical production schema.
        Schema::table('order_products', function (Blueprint $table) {
            $table->string('sku')->nullable();
            $table->string('image')->nullable();
        });
        Mail::fake();
        Storage::fake('qr');
        Http::fake(['hub3.bigfish.software/*' => Http::response('', 503)]);
        $gatewayKey = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($gatewayKey, $privateKey);
        $package = base64_encode(json_encode(['sid' => '000000000000010', 'cn' => '10000001',
            'idx' => 1, 'pk' => $privateKey, 'pc' => openssl_pkey_get_details($gatewayKey)['key']]));
        $this->setting('currency', 'list', [['code' => 'EUR', 'main' => true, 'status' => true,
            'value' => 1, 'decimal_places' => 2, 'symbol_left' => '', 'symbol_right' => '€']]);
        $this->setting('geo_zone', 'list', [['id' => 1, 'title' => 'HR', 'state' => ['Hrvatska'], 'status' => true]]);
        foreach (['flat', 'bank', 'mypos'] as $code) {
            $title = ['hr' => $code, 'en' => $code];
            $this->setting($code === 'flat' ? 'shipping' : 'payment', 'list.'.$code, [[
                'code' => $code, 'title' => $title, 'status' => true, 'sort_order' => 1, 'geo_zone' => 1,
                'data' => ['price' => $code === 'flat' ? 5.99 : 0, 'short_description' => $title,
                    'time' => '3 dana', 'test' => true, 'mypos_virtual_configuration_package_test' => $package,
                    'mypos_set_url_notify' => '/mypos/notify'],
            ]]);
        }
        DB::table('products')->insert(['id' => 1, 'sku' => 'TEST-1', 'price' => 3.90,
            'quantity' => 8, 'status' => 1, 'decrease' => 1]);
        DB::table('product_translations')->insert(['product_id' => 1, 'lang' => 'hr', 'name' => 'Test & artikl',
            'slug' => 'test-artikl', 'url' => '/test-artikl']);
        $this->withSession(['locale' => 'hr']);
        $this->postJson('/api/v2/cart/add', ['item' => ['id' => 1, 'quantity' => 2]])->assertOk()->assertJsonPath('count', 2);
        $this->get(route('kosarica'))->assertOk()->assertSeeText('Dovršeno');
        $this->get(route('naplata'))->assertOk()->assertSeeText('Dovršeno');

        Livewire::test(Checkout::class)
            ->set('address.fname', 'Test')->set('address.lname', 'Kupac')
            ->set('address.email', 'kupac@example.test')->set('address.phone', '000000000')
            ->set('address.address', 'Testna 1')->set('address.city', 'Šibenik')->set('address.zip', '22000')
            ->call('changeStep', 'dostava')->assertSet('step', 'dostava')
            ->call('selectShipping', 'flat')->call('changeStep', 'placanje')->assertSet('step', 'placanje')
            ->call('selectPayment', $method === 'bank' ? 'mypos' : 'bank')->assertHasNoErrors()
            ->assertSeeHtml('id="checkout-payment-choice"');
        $this->post(route('pregled'), ['payment' => 'invalid'])->assertSessionHasErrors('payment');
        $review = $this->post(route('pregled'), ['payment' => $method])->assertOk()->assertSeeText('Dovršeno');
        $this->get(route('pregled'))->assertOk()->assertSeeText('Dovršeno');
        $review->assertSeeText($method === 'bank' ? 'Potvrdi narudžbu' : 'Nastavi na plaćanje karticom');
        $this->assertSame(1, substr_count($review->getContent(), 'id="checkout-terms"'));
        $id = DB::table('orders')->value('id');
        $this->assertDatabaseHas('orders', ['id' => $id, 'total' => 13.79, 'payment_code' => $method, 'order_status_id' => 8]);

        if ($method === 'bank') {
            $this->post(route('checkout'), ['terms' => 'on', 'provjera' => $id])->assertRedirect(route('checkout.success'));
            $this->assertDatabaseHas('orders', ['id' => $id, 'order_status_id' => 1]);
            Mail::assertSent(OrderSent::class, 1);
        } else {
            $handoff = $this->post(route('checkout'), ['terms' => 'on', 'mypos_checkout' => $id])->assertOk();
            $doc = new \DOMDocument();
            $doc->loadHTML($handoff->getContent());
            $this->assertSame('https://mypos.com/vmp/checkout-test', $doc->getElementById('mypos-payment')->getAttribute('action'));
            $fields = [];
            foreach ($doc->getElementsByTagName('input') as $input) {
                $fields[$input->getAttribute('name')] = $input->getAttribute('value');
            }
            $signature = base64_decode(array_pop($fields));
            $this->assertSame(1, openssl_verify(base64_encode(implode('-', $fields)), $signature,
                openssl_pkey_get_details($gatewayKey)['key'], OPENSSL_ALGO_SHA256));
            $this->assertSame('13.79', $fields['Amount']);
            $this->assertSame('EUR', $fields['Currency']);
            $this->assertSame('Test & artikl', $fields['Article_1']);
            foreach (['IPCPurchaseNotify' => 'URL_Notify', 'IPCPurchaseOK' => 'URL_OK'] as $action => $destination) {
                $receipt = ['IPCmethod' => $action, 'SID' => $fields['SID'], 'Amount' => $fields['Amount'],
                    'Currency' => $fields['Currency'], 'OrderID' => $fields['OrderID'], 'IPC_Trnref' => 'test-transaction'];
                openssl_sign(base64_encode(implode('-', $receipt)), $signature, $gatewayKey, OPENSSL_ALGO_SHA256);
                $receipt['Signature'] = base64_encode($signature);
                $result = $this->post($fields[$destination], $receipt);
                if ($action === 'IPCPurchaseNotify') {
                    $result->assertOk()->assertContent('OK');
                    Mail::assertSent(OrderSent::class, 1);
                } else {
                    $result->assertRedirect(route('checkout.success'));
                }
            }
            $this->assertDatabaseHas('orders', ['id' => $id, 'order_status_id' => 3]);
        }
        config(['app.env' => 'production']);
        $receipt = $this->get(route('checkout.success'))->assertOk()->assertSeeText('Dovršeno')
            ->assertSee('window.dataLayer.push(purchase)', false);
        $this->assertSame('purchase', $receipt->viewData('data')['google_tag_manager']['event']);
        $this->assertSame((string) $id, $receipt->viewData('data')['google_tag_manager']['ecommerce']['transaction_id']);
        if ($method === 'bank') {
            $receipt->assertSeeText(config('storefront.bank.iban'))->assertSeeText('13.79')->assertDontSee('alt="QR"', false);
        }
        $this->get(route('checkout.success'))->assertOk()->assertSeeText('Dovršeno');
        $this->assertDatabaseHas('products', ['id' => 1, 'quantity' => 6]);
    }

    public function test_titles_on_public_routes(): void
    {
        $this->withoutExceptionHandling();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        foreach ([[1, 0, 'Jakne', 'jakne'], [2, 0, 'Paketi', 'paketi'], [3, 1, 'Zimske', 'zimske']] as [$id, $parent, $title, $slug]) {
            DB::table('categories')->insert(['id' => $id, 'parent_id' => $parent, 'group' => 'kategorija-proizvoda', 'status' => true]);
            DB::table('category_translations')->insert(['category_id' => $id, 'lang' => 'hr', 'title' => $title, 'slug' => $slug]);
        }
        foreach (['/kontakt' => 'Kontakt', '/faq' => 'Česta pitanja (FAQ)', '/kategorija-proizvoda/jakne' => 'Jakne',
            '/kategorija-proizvoda/paketi' => 'Paketi', '/kategorija-proizvoda/jakne/zimske' => 'Zimske'] as $url => $title) {
            $page = $this->withSession(['locale' => 'hr'])->get($url)->assertOk();
            $this->assertMatchesRegularExpression('~<title>\s*'.preg_quote($title, '~').' - Top Tim - Better way to stay in the game\s*</title>~u', $page->getContent());
        }
    }

    public static function methods(): array
    {
        return [['bank'], ['mypos']];
    }

    private function setting(string $code, string $key, array $items): void
    {
        DB::table('settings')->insert(['code' => $code, 'key' => $key, 'value' => json_encode($items), 'json' => true]);
    }
}
