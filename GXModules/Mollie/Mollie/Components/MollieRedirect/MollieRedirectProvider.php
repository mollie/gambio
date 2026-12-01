<?php


namespace Mollie\Gambio\MollieRedirect;

use Mollie\BusinessLogic\Http\Proxy;
use Mollie\BusinessLogic\OrderReference\OrderReferenceService;
use Mollie\BusinessLogic\PaymentMethod\Model\PaymentMethodConfig;
use Mollie\Gambio\Mappers\OrderStatusMapper;
use Mollie\Gambio\OrderReset\OrderResetService;
use Mollie\Gambio\Utility\MollieTranslator;
use Mollie\Gambio\Utility\UrlProvider;
use Mollie\Infrastructure\Logger\Logger;
use Mollie\Infrastructure\ServiceRegister;

/**
 * Class MollieRedirectProvider
 *
 * @package Mollie\Gambio\MollieRedirect
 */
class MollieRedirectProvider
{
    /**
     * Mollie statuses meaning the customer did not pay (payments API and orders API).
     */
    const ABORTED_STATUSES = ['canceled', 'failed', 'expired'];

    /**
     * Mollie statuses meaning the customer came back without finishing the payment.
     * Not applied to the methods in OPEN_IS_NORMAL_PREFIXES.
     */
    const UNFINISHED_STATUSES = ['open', 'created'];

    /**
     * Payment modules whose payment can legitimately still be "open" when the customer returns:
     * bank transfer (open until the money arrives) and Klarna (open until Klarna confirms).
     * For these only canceled/failed/expired count as aborted.
     */
    const OPEN_IS_NORMAL_PREFIXES = ['mollie_banktransfer', 'mollie_klarna'];

    /**
     * Statuses whose webhook already resets stock (OrderTransitionService::expireOrder),
     * so the redirect must not reset it a second time.
     */
    const STATUSES_RESET_BY_WEBHOOK = ['expired'];

    /**
     * @var \OrderReadServiceInterface
     */
    private $orderReadService;
    /**
     * @var OrderStatusMapper
     */
    private $statusMapper;
    /**
     * @var OrderResetService
     */
    private $orderResetService;

    /**
     * PaymentLinkProvider constructor.
     */
    public function __construct()
    {
        $this->orderReadService = \StaticGXCoreLoader::getService('OrderRead');
        $this->orderResetService = new OrderResetService();
        $this->statusMapper = new OrderStatusMapper();
    }

    /**
     * Returns success or payment selection link, depending on order status
     *
     * @param int $orderId
     *
     * @return string
     * @throws \Mollie\Infrastructure\ORM\Exceptions\RepositoryNotRegisteredException
     */
    public function getRedirectUrl($orderId)
    {
        /** @var \OrderInterface $order */
        $order = $this->orderReadService->getOrderById(new \IdType($orderId));
        if ($order) {
            $statusMapping = $this->statusMapper->getStatusMap();
            $locallyCanceled = (int)$order->getStatusId() === (int)$statusMapping['mollie_canceled'];

            // The customer usually returns before Mollie's webhook has updated the local order status
            // (e.g. Apple Pay aborted -> "back to shop"). Ask Mollie directly instead of trusting the local status,
            // otherwise the order is finalized in checkout_process.php (confirmation mail, success page)
            // and only afterwards switched to "canceled" by the webhook.
            $mollieStatus = $this->_getMollieStatus($orderId);
            $paymentModule = $order->getPaymentType()->getModule();

            $aborted = $locallyCanceled
                || in_array($mollieStatus, self::ABORTED_STATUSES, true)
                || (
                    in_array($mollieStatus, self::UNFINISHED_STATUSES, true)
                    && !$this->_isOpenNormalFor($paymentModule)
                );

            if ($aborted) {
                // Restock only when the payment is definitely dead on Mollie's side and the webhook does not do it.
                // An "open" payment is left alone: if it expires later, the expire webhook restocks it.
                $definitelyDead = $locallyCanceled || in_array($mollieStatus, self::ABORTED_STATUSES, true);
                if ($definitelyDead && !in_array($mollieStatus, self::STATUSES_RESET_BY_WEBHOOK, true)) {
                    $this->_resetOrderOnce($orderId);
                }

                return $this->_getCanceledPaymentUrl($order);
            }
        }

        /** @var \shoppingCart_ORIGIN $cart */
        $cart = $_SESSION['cart'];
        $redirectPage = !empty($cart->contents) ? 'checkout_process.php' : 'checkout_success.php';

        return UrlProvider::generateShopUrl($redirectPage);
    }

    /**
     * @param string $paymentModule Gambio payment module code, e.g. "mollie_klarnapaylater"
     *
     * @return bool
     */
    private function _isOpenNormalFor($paymentModule)
    {
        foreach (self::OPEN_IS_NORMAL_PREFIXES as $prefix) {
            if (strpos((string)$paymentModule, $prefix) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Fetches the live payment/order status from Mollie.
     *
     * @param int $orderId
     *
     * @return string|null Mollie status, or null if it could not be determined
     */
    private function _getMollieStatus($orderId)
    {
        try {
            /** @var OrderReferenceService $orderReferenceService */
            $orderReferenceService = ServiceRegister::getService(OrderReferenceService::CLASS_NAME);
            $reference = $orderReferenceService->getByShopReference($orderId);
            if (!$reference || !$reference->getMollieReference()) {
                return null;
            }

            /** @var Proxy $proxy */
            $proxy = ServiceRegister::getService(Proxy::CLASS_NAME);
            $resource = $reference->getApiMethod() === PaymentMethodConfig::API_METHOD_ORDERS
                ? $proxy->getOrder($reference->getMollieReference())
                : $proxy->getPayment($reference->getMollieReference());

            return $resource->getStatus() ?: null;
        } catch (\Exception $exception) {
            Logger::logWarning("Could not fetch Mollie status for order {$orderId}: {$exception->getMessage()}");

            return null;
        }
    }

    /**
     * Prevents restocking twice when the customer hits the return URL more than once.
     *
     * @param int $orderId
     */
    private function _resetOrderOnce($orderId)
    {
        if (!isset($_SESSION['mollie_reset_orders']) || !is_array($_SESSION['mollie_reset_orders'])) {
            $_SESSION['mollie_reset_orders'] = [];
        }

        if (in_array((int)$orderId, $_SESSION['mollie_reset_orders'], true)) {
            return;
        }

        $this->orderResetService->resetOrder($orderId);
        $_SESSION['mollie_reset_orders'][] = (int)$orderId;
    }

    /**
     * @param \OrderInterface $order
     *
     * @return string
     */
    private function _getCanceledPaymentUrl(\OrderInterface $order)
    {
        /** @var \shoppingCart_ORIGIN $cart */
        $cart = $_SESSION['cart'];
        if (!empty($cart->contents)) {
            // Forget the aborted temporary order so the next payment method creates a fresh one
            // instead of checkout_process.php finalizing the canceled order.
            if (isset($_SESSION['tmp_oID']) && (int)$_SESSION['tmp_oID'] === (int)$order->getOrderId()) {
                unset($_SESSION['tmp_oID']);
            }

            $lang = new MollieTranslator();
            $paymentClass = $order->getPaymentType()->getModule();
            $_SESSION[$paymentClass . '_error'] = $lang->translate('mollie.payment.webhook.notification.order_cancel_error.description');

            return UrlProvider::generateShopUrl('checkout_payment.php', '', ['payment_error' => $paymentClass]);
        }

        return UrlProvider::generateShopUrl('account_history_info.php', '', ['order_id' => $order->getOrderId()]);
    }
}
