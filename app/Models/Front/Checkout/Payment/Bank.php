<?php

namespace App\Models\Front\Checkout\Payment;

use App\Models\Back\Orders\Order;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Class Bank
 * @package App\Models\Front\Checkout\Payment
 */
class Bank
{

    /**
     * @var int
     */
    private $order;

    /**
     * @var string
     */
    private $barcode_url = 'https://hub3.bigfish.software/api/v2/barcode';


    /**
     * Cod constructor.
     *
     * @param $order
     */
    public function __construct($order)
    {
        $this->order = $order;
    }


    /**
     * @param null $payment_method
     *
     * @return \Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
     */
    public function resolveFormView($payment_method = null)
    {
        $data['order_id'] = $this->order->id;

        $pozivnabroj = $this->order->id . '-' . $this->order->created_at->format('ym');

        $total = str_replace(',', '', number_format($this->order->total, 2, ',', ''));

        $data['firstname'] = $this->order->payment_fname;
        $data['lastname']  = $this->order->payment_lname;
        $data['address']   = $this->order->payment_address;
        $data['city']      = $this->order->payment_city;
        $data['country']   = $this->order->payment_state;
        $data['postcode']  = $this->order->payment_zip;
        $data['phone']     = $this->order->payment_phone;
        $data['email']     = $this->order->payment_email;

        $hubstring = array(
            'renderer' => 'image',
            'options'  =>
                array(
                    "format"  => "jpg",
                    "padding" => 20,
                    "color"   => "#2c3e50",
                    "bgColor" => "#fff",
                    "scale"   => 3,
                    "ratio"   => 3
                ),
            'data'     =>
                array(
                    'amount'      => (int)$total,
                    'currency'    => 'EUR',
                    'sender'      =>
                        array(
                            'name'   => $data['firstname'] . ' ' . $data['lastname'],
                            'street' => $data['address'],
                            'place'  => $data['postcode'] . ' ' . $data['city'],
                        ),
                    'receiver'    =>
                        array(
                            'name'      => 'Top Tim d.o.o.',
                            'street'    => 'Put Gvozdenova 283',
                            'place'     => '22000 Šibenik ',
                            'iban'      => config('storefront.bank.iban'),
                            'model'     => '00',
                            'reference' => $pozivnabroj,
                        ),
                    'purpose'     => 'CMDT',
                    'description' => 'Narudžba ' . $pozivnabroj,
                ),
        );

        $path = $this->order->id . '.jpg';
        try {
            $response = Http::connectTimeout(2)->timeout(5)->post($this->barcode_url, $hubstring);
            $image = $response->successful() ? $response->body() : '';
        } catch (ConnectionException $exception) {
            $image = '';
        }

        if (str_starts_with($image, "\xFF\xD8\xFF")) {
            Storage::disk('qr')->put($path, $image);
        } else {
            // A previous draft may have a different amount. Manual transfer details remain available.
            Storage::disk('qr')->delete($path);
        }

        return view('front.checkout.payment.bank', compact('data'));
    }


    /**
     * @param Order $order
     * @param null  $request
     *
     * @return bool
     */
    public function finishOrder(Order $order, $request = null): bool
    {
        // HARD GUARD: ne završavaj narudžbu bez proizvoda
        if ($order->products()->count() < 1) {
            Log::warning('Bank finish blocked: order has no products', [
                'order_id' => $order->id,
                'payment_code' => 'bank',
            ]);

            return false;
        }

        return (bool) $order->update([
            'order_status_id' => config('settings.order.status.new')
        ]);
    }

}
