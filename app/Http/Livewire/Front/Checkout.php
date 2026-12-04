<?php

namespace App\Http\Livewire\Front;

use App\Helpers\Country;
use App\Helpers\Currency;
use App\Helpers\Helper;
use App\Helpers\Session\CheckoutSession;
use App\Models\Back\Settings\Settings;
use App\Models\Front\AgCart;
use App\Models\Front\Checkout\GeoZone;
use App\Models\Front\Checkout\PaymentMethod;
use App\Models\Front\Checkout\ShippingMethod;
use App\Models\TagManager;
use App\Services\CheckoutMethodResolver;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Checkout extends Component
{

    /**
     * @var string
     */
    public $step = '';

    /**
     * @var string
     */
    public $is_free_shipping = '';

    /**
     * @var array
     */
    public $login = [
        'email' => '',
        'pass' => '',
        'remember' => false
    ];

    /**
     * @var string[]
     */
    public $address = [
        'fname' => '',
        'lname' => '',
        'email' => '',
        'phone' => '',
        'address' => '',
        'city' => '',
        'zip' => '',
        'company' => '',
        'oib' => '',
        'state' => '',
    ];

    /**
     * @var string
     */
    public $shipping = '';

    /**
     * @var string
     */
    public $payment = '';

    /**
     * @var int|bool
     */
    public $secondary_price = false;

    /**
     * @var array
     */
    public $gdl = [];

    public $gdl_event = '';

    public $gdl_shipping = false;

    public $gdl_payment = false;

    protected $cart = false;

    public $comment = '';
    public $view_comment = false;

    /**
     * @var string[]
     */
    protected $address_rules = [
        'address.fname' => 'required',
        'address.lname' => 'required',
        'address.email' => 'required|email',
        'address.phone' => 'required',
        'address.address' => 'required',
        'address.city' => 'required',
        'address.zip' => 'required',
        'address.state' => 'required',
        /*'address.company' => '',
        'address.oib' => '',*/
    ];

    /**
     * @var string[]
     */
    protected $shipping_rules = [
        'shipping' => 'required',
    ];

    /**
     * @var string[]
     */
    protected $payment_rules = [
        'payment' => 'required',
    ];

    /**
     * @var \string[][]
     */
    protected $queryString = ['step' => ['except' => '']];


    /**
     *
     */
    public function mount()
    {
        if (CheckoutSession::hasAddress()) {
            $address = CheckoutSession::getAddress();

            //$this->stateSelected($address['state']);

            $this->setAddress($address);
        } else {


            $this->setAddress();
        }

        if (CheckoutSession::hasShipping()) {
            $this->shipping = CheckoutSession::getShipping();
        } else {
            $available = app(CheckoutMethodResolver::class)->shipping((string) $this->address['state']);
            $default = $available->firstWhere('code', 'flat') ?: $available->first();
            if ($default) {
                $this->selectShipping($default->code);
            }
        }

        if (CheckoutSession::hasPayment()) {
            $this->payment = CheckoutSession::getPayment();
        } else {
            $available = app(CheckoutMethodResolver::class)->payments((string) $this->address['state'], (string) $this->shipping);
            $default = $available->firstWhere('code', 'mypos') ?: $available->first();
            if ($default) {
                $this->selectPayment($default->code);
            }
        }

        if (CheckoutSession::hasComment()) {
            $this->comment = CheckoutSession::getComment();
        }

        $this->secondary_price = Currency::secondary() ? Currency::secondary()->value : false;

        $this->checkCart();

        $this->changeStep($this->step);
    }


    public function updatingComment($value)
    {
        $this->comment = $value;

        CheckoutSession::setComment($this->comment);
    }



    /**
     * @throws \Illuminate\Validation\ValidationException
     */
    public function authUser()
    {
        // Authentication always uses Fortify's throttling and two-factor pipeline.
        $this->login['pass'] = '';
        session(['url.intended' => route('naplata')]);

        return redirect()->route('login');
    }


    /**
     * @param string $step
     */
    public function changeStep(string $step = '')
    {
        $this->checkCart();

        if (in_array($step, ['', 'podaci']) && $this->cart) {
            $this->gdl = TagManager::getGoogleCartDataLayer($this->cart->get());
            $this->gdl_event = 'begin_checkout';
            $this->gdl_shipping = false;
            $this->gdl_payment = false;
        }
        // Podaci
        if ($step == '') {
            $step = 'podaci';

            if (CheckoutSession::hasStep()) {
                $step = CheckoutSession::getStep();
            }
        }

        // Dostava
        if (in_array($step, ['dostava', 'placanje']) && $this->cart) {
            $this->setAddress($this->address);
            $this->validate($this->address_rules);

            if ($step == 'dostava' && $this->shipping != '') {
                $this->checkShipping($this->shipping);
                $this->gdl = TagManager::getGoogleCartDataLayer($this->cart->get());
                $this->gdl_event = 'add_shipping_info';
            }

            if ($step == 'placanje' && $this->payment != '') {
                $this->checkPayment($this->payment);
                $this->gdl = TagManager::getGoogleCartDataLayer($this->cart->get());
                $this->gdl_event = 'add_payment_info';
            }
        }

        // Dostava
        if ($step == 'dostava') {
            $this->validate($this->address_rules);
        }

        // Plaćanje
        if ($step == 'placanje') {
            $this->validate($this->shipping_rules);
        }

        $this->step = $step;

        CheckoutSession::setStep($step);
    }


    /**
     * @param string $state
     */
    public function stateSelected($state)
    {
        $this->setAddress(['state' => $state], true);

        CheckoutSession::forgetShipping();
        $this->shipping = '';
        $this->comment = '';
        CheckoutSession::forgetPayment();
        $this->payment = '';

        $this->render();
    }


    /**
     * @param string $shipping
     */
    public function selectShipping(string $shipping)
    {
        if (! app(CheckoutMethodResolver::class)->shipping((string) $this->address['state'])->contains('code', $shipping)) {
            throw ValidationException::withMessages(['shipping' => 'Odaberite dostupnu dostavu za navedenu državu.']);
        }
        $this->shipping = $shipping;

        $this->checkShipping($shipping);

        CheckoutSession::setShipping($shipping);
        $this->dispatch('checkout-shipping-updated');

       // return redirect()->route('naplata', ['step' => 'dostava']);
    }


    /**
     * @param string $payment
     */
    public function selectPayment(string $payment)
    {
        if (! app(CheckoutMethodResolver::class)->payments((string) $this->address['state'], (string) $this->shipping)->contains('code', $payment)) {
            throw ValidationException::withMessages(['payment' => 'Odaberite dostupan način plaćanja.']);
        }
        $this->payment = $payment;

        $this->checkPayment($payment);

        CheckoutSession::setPayment($payment);
    }


    public function reviewOrder()
    {
        $this->validate($this->payment_rules);
        $this->selectPayment($this->payment);

        return redirect()->route('pregled');
    }

    /**
     * @return \Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
     */
    public function render()
    {
        $this->checkCart();
        $cart = $this->cart ? $this->cart->get() : [];

        return view('livewire.front.checkout', [
            'shippingMethods' => app(CheckoutMethodResolver::class)->shipping((string) $this->address['state'], $cart),
            'paymentMethods' => app(CheckoutMethodResolver::class)->payments((string) $this->address['state'], (string) $this->shipping, $cart)->sortBy('sort_order'),
            'countries' => Country::list()
        ]);
    }


    /**
     * @param array $value
     *
     * @return array
     */
    private function setAddress(array $value = [], bool $only_state = false)
    {
        if ( ! empty($value)) {
            $value['state'] = isset($value['state']) ? $value['state'] : 'Hrvatska';

            if ($only_state) {
                $this->address['state'] = $value['state'];

            } else {
                if ($value['fname'] == '' || $value['lname'] == '') {
                    $this->fillUserAddress();

                } else {
                    $this->address = [
                        'fname' => $value['fname'],
                        'lname' => $value['lname'],
                        'email' => $value['email'],
                        'phone' => $value['phone'],
                        'address' => $value['address'],
                        'city' => $value['city'],
                        'company' => $value['company'],
                        'oib' => $value['oib'],
                        'zip' => $value['zip'],
                        'state' => $value['state'],
                    ];
                }
            }
        } else {
            $this->fillUserAddress();
        }

        CheckoutSession::setAddress($this->address);

        if ($this->address['state'] == 'Croatia') {
            $this->address['state'] = 'Hrvatska';
        }

        if ($this->address['state'] == '') {
            $this->stateSelected('Hrvatska');
        }

        return $this->address;
    }


    /**
     * @param string $shipping
     *
     * @return void
     */
    private function checkShipping(string $shipping): void
    {
        if ($shipping == 'pickup') {
            $this->gdl_shipping = 'osobno preuzimanje';
        } else {
            $this->gdl_shipping = 'dostava';
        }

        if ($shipping == 'gls_eu') {
            $this->view_comment = true;
        } else {
            $this->view_comment = false;
        }
    }


    /**
     * @param string $payment
     *
     * @return void
     */
    private function checkPayment(string $payment): void
    {
        if ($payment == 'bank') {
            $this->gdl_payment = 'uplatnica';
        } elseif ($payment == 'cod') {
            $this->gdl_payment = 'pouzeće';
        } else {
            $this->gdl_payment = 'kartica';
        }
    }


    /**
     * @return void
     */
    private function checkCart(): void
    {
        if (session()->has(config('session.cart'))) {
            $this->cart = new AgCart(session(config('session.cart')));
        }
    }


    /**
     * @return void
     */
    private function fillUserAddress(): void
    {
        if (auth()->user()) {
            $this->address = [
                'fname' => auth()->user()->details->fname,
                'lname' => auth()->user()->details->lname,
                'email' => auth()->user()->email,
                'phone' => auth()->user()->details->phone,
                'address' => auth()->user()->details->address,
                'city' => auth()->user()->details->city,
                'company' => auth()->user()->details->company,
                'oib' => auth()->user()->details->oib,
                'zip' => auth()->user()->details->zip,
                'state' => auth()->user()->details->state
            ];
        }
    }
}
