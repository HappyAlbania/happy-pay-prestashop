<?php
/**
 * @copyright Happy Pay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 */
declare(strict_types=1);

namespace HappyPay\PrestaShop;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The customer's side: offering Happy Pay, placing the order, and giving the cart back when it was not paid.
 */
final class Checkout
{
    /** The only currency Happy Pay takes: Albanian lek. */
    public const CURRENCY = 'ALL';

    /** Cookie field with the payment the visitor started last. */
    private const COOKIE_FIELD = 'happypay_payment';

    public function __construct(private \Happypay $module, private \Context $context)
    {
    }

    /**
     * Whether Happy Pay can be offered for a cart.
     */
    public function isAvailable(\Cart $cart): bool
    {
        $shopId = (int) $cart->id_shop;

        return Config::isOn(Config::ENABLED, $shopId)
            && (new \Currency((int) $cart->id_currency))->iso_code === self::CURRENCY
            && !Environment::getCurrent($shopId)->getMissingFields()
            && strpos(Payments::getCallbackUrl($shopId), 'https://') === 0;
    }

    /**
     * Places the order for the current cart and returns the address of its payment page.
     *
     * @throws ApiException When the payment page could not be opened. The order is cancelled and the customer has the
     *                      cart back.
     */
    public function start(): string
    {
        $cartId = (int) $this->context->cart->id;
        $this->cancelEarlierPayment();

        $payment = Payment::withLock($cartId, function (?Payment $payment): Payment {
            return $payment ?? $this->placeOrder();
        });
        $this->remember($payment);
        try {
            return (new Payments())->open($cartId);
        } catch (ApiException $exception) {
            (new Payments())->cancel($cartId, 'not_opened', ['error' => $exception->getMessage()]);
            $this->giveCartBack($payment);
            throw $exception;
        }
    }

    /**
     * The payment this visitor started last, while it can still be paid.
     */
    public function findOpenPayment(): ?Payment
    {
        $paymentId = (int) ($this->context->cookie->{self::COOKIE_FIELD} ?? 0);
        $payment = $paymentId > 0 ? Payment::find($paymentId) : null;

        return $payment !== null && $payment->status === Payment::OPEN ? $payment : null;
    }

    /**
     * Fills the visitor's empty cart with the products of an order that was not paid.
     *
     * PrestaShop closes a cart as soon as it becomes an order. Without this, a customer who cancels the payment would
     * have to start all over.
     */
    public function giveCartBack(Payment $payment): void
    {
        unset($this->context->cookie->{self::COOKIE_FIELD});

        $orderedCart = new \Cart($payment->cartId);
        $hasProducts = (int) $this->context->cart->id !== $payment->cartId && $this->context->cart->nbProducts() > 0;
        $isSameCustomer = (int) $this->context->customer->id === (int) $orderedCart->id_customer;
        if ($hasProducts || !$isSameCustomer) {
            return;
        }
        $copy = $orderedCart->duplicate();
        if (!$copy || !\Validate::isLoadedObject($copy['cart'])) {
            return;
        }

        $this->context->cart = $copy['cart'];
        $this->context->cookie->id_cart = (int) $copy['cart']->id;
        foreach ($orderedCart->getCartRules() as $rule) {
            $voucher = new \CartRule((int) $rule['id_cart_rule']);
            if ($voucher->checkValidity($this->context, false, false)) {
                $this->context->cart->addCartRule((int) $voucher->id);
            }
        }
        \CartRule::autoAddToCart($this->context);
        $this->context->cookie->write();
    }

    /**
     * Creates the order in the status "Awaiting Happy Pay payment", before the customer pays. This reserves the
     * products and fixes the total.
     */
    private function placeOrder(): Payment
    {
        $cart = $this->context->cart;
        $environment = Environment::getCurrent((int) $cart->id_shop);
        $customer = new \Customer((int) $cart->id_customer);

        HeldEmails::start();
        try {
            $this->module->validateOrder(
                (int) $cart->id,
                Installer::getAwaitingStateId(),
                (float) $cart->getOrderTotal(true, \Cart::BOTH),
                $this->module->displayName . ($environment->isTesting() ? ' (TEST)' : ''),
                null,
                [],
                (int) $cart->id_currency,
                false,
                $customer->secure_key
            );
        } finally {
            $heldEmails = HeldEmails::stop();
        }

        return Payment::create((int) $cart->id, (int) $cart->id_shop, $environment->name, $heldEmails);
    }

    /**
     * The customer went back and orders again: the earlier order must not be paid as well.
     */
    private function cancelEarlierPayment(): void
    {
        $earlier = $this->findOpenPayment();
        if ($earlier === null || $earlier->cartId === (int) $this->context->cart->id) {
            return;
        }
        try {
            (new Payments())->cancel($earlier->cartId, 'replaced');
        } catch (\Exception $exception) {
            // It will time out. The new order does not depend on it.
            Logger::warning('Cart ' . $earlier->cartId . ' could not be cancelled: ' . $exception->getMessage());
        }
    }

    private function remember(Payment $payment): void
    {
        $this->context->cookie->{self::COOKIE_FIELD} = $payment->id;
        $this->context->cookie->write();
    }
}
