<?php

namespace Mollie\Gambio\Utility;

/**
 * Minimum order value per Mollie payment method.
 *
 * Config keys per method (e.g. MODULE_PAYMENT_MOLLIE_PAYPAL_...):
 *  - MIN_ORDER_VALUE          amount, 0/empty = no minimum
 *  - MIN_ORDER_INCL_SHIPPING  'true' = shipping costs count towards the minimum, 'false' = goods value only
 *
 * @package Mollie\Gambio\Utility
 */
class MinOrderValue
{
    const KEY_VALUE = 'MIN_ORDER_VALUE';
    const KEY_INCL_SHIPPING = 'MIN_ORDER_INCL_SHIPPING';

    const DEFAULT_VALUE = 0;
    const DEFAULT_INCL_SHIPPING = 'true';

    /**
     * Texts per Gambio language directory. English is the fallback.
     */
    private static $texts = [
        'german'  => [
            'value_title'    => 'Mindestbestellwert',
            'value_desc'     => 'Die Zahlungsart wird im Checkout erst ab diesem Bestellwert angeboten. 0 oder leer = kein Mindestbestellwert.',
            'shipping_title' => 'Versandkosten beim Mindestbestellwert einrechnen',
            'shipping_desc'  => 'An: Bestellwert inklusive Versandkosten. Aus: nur der Warenwert zählt.',
            'error'          => 'Diese Zahlungsart ist erst ab einem Bestellwert von %s verfügbar. Bitte wählen Sie eine andere Zahlungsart.',
            'yes'            => 'Ja',
            'no'             => 'Nein',
        ],
        'english' => [
            'value_title'    => 'Minimum order value',
            'value_desc'     => 'The payment method is only offered in the checkout from this order value on. 0 or empty = no minimum.',
            'shipping_title' => 'Include shipping costs in minimum order value',
            'shipping_desc'  => 'On: order value including shipping costs. Off: only the value of the goods counts.',
            'error'          => 'This payment method is only available for orders of %s or more. Please choose another payment method.',
            'yes'            => 'Yes',
            'no'             => 'No',
        ],
        'dutch'   => [
            'value_title'    => 'Minimale bestelwaarde',
            'value_desc'     => 'De betaalmethode wordt pas vanaf deze bestelwaarde aangeboden. 0 of leeg = geen minimum.',
            'shipping_title' => 'Verzendkosten meetellen voor minimale bestelwaarde',
            'shipping_desc'  => 'Aan: bestelwaarde inclusief verzendkosten. Uit: alleen de waarde van de producten telt.',
            'error'          => 'Deze betaalmethode is pas beschikbaar vanaf een bestelwaarde van %s. Kies een andere betaalmethode.',
            'yes'            => 'Ja',
            'no'             => 'Nee',
        ],
        'french'  => [
            'value_title'    => 'Montant minimum de commande',
            'value_desc'     => 'Le moyen de paiement n\'est proposé qu\'à partir de ce montant. 0 ou vide = pas de minimum.',
            'shipping_title' => 'Inclure les frais de port dans le montant minimum',
            'shipping_desc'  => 'Activé : montant frais de port inclus. Désactivé : seule la valeur des articles compte.',
            'error'          => 'Ce moyen de paiement n\'est disponible qu\'à partir de %s. Veuillez choisir un autre moyen de paiement.',
            'yes'            => 'Oui',
            'no'             => 'Non',
        ],
        'italian' => [
            'value_title'    => 'Valore minimo dell\'ordine',
            'value_desc'     => 'Il metodo di pagamento viene offerto solo a partire da questo valore. 0 o vuoto = nessun minimo.',
            'shipping_title' => 'Includere le spese di spedizione nel valore minimo',
            'shipping_desc'  => 'Attivo: valore dell\'ordine incluse le spese di spedizione. Disattivo: conta solo il valore della merce.',
            'error'          => 'Questo metodo di pagamento è disponibile solo per ordini a partire da %s. Scegli un altro metodo di pagamento.',
            'yes'            => 'Sì',
            'no'             => 'No',
        ],
        'spanish' => [
            'value_title'    => 'Importe mínimo de pedido',
            'value_desc'     => 'El método de pago solo se ofrece a partir de este importe. 0 o vacío = sin mínimo.',
            'shipping_title' => 'Incluir gastos de envío en el importe mínimo',
            'shipping_desc'  => 'Activado: importe con gastos de envío. Desactivado: solo cuenta el valor de los productos.',
            'error'          => 'Este método de pago solo está disponible para pedidos a partir de %s. Elija otro método de pago.',
            'yes'            => 'Sí',
            'no'             => 'No',
        ],
    ];

    /**
     * Defines the admin TITLE/DESC constants for the given payment module code (e.g. "mollie_paypal").
     *
     * @param string $code
     */
    public static function defineTexts($code)
    {
        $prefix = 'MODULE_PAYMENT_' . strtoupper($code) . '_';
        $map    = [
            self::KEY_VALUE . '_TITLE'         => 'value_title',
            self::KEY_VALUE . '_DESC'          => 'value_desc',
            self::KEY_INCL_SHIPPING . '_TITLE' => 'shipping_title',
            self::KEY_INCL_SHIPPING . '_DESC'  => 'shipping_desc',
        ];

        foreach ($map as $suffix => $textKey) {
            if (!defined($prefix . $suffix)) {
                define($prefix . $suffix, static::text($textKey));
            }
        }
    }

    /**
     * @param string $textKey
     *
     * @return string
     */
    public static function text($textKey)
    {
        $language = isset($_SESSION['language']) ? $_SESSION['language'] : 'english';
        $texts    = isset(static::$texts[$language]) ? static::$texts[$language] : static::$texts['english'];

        return $texts[$textKey];
    }

    /**
     * Configured minimum for the payment module, 0 if none.
     *
     * @param string $code
     *
     * @return float
     */
    public static function getMinimum($code)
    {
        $value = static::_constant($code, self::KEY_VALUE);

        return max(0.0, (float)str_replace(',', '.', trim((string)$value)));
    }

    /**
     * Whether the order (Gambio's global $order) reaches the minimum order value of the payment module.
     *
     * @param string $code
     * @param object $order
     *
     * @return bool
     */
    public static function isReached($code, $order)
    {
        $minimum = static::getMinimum($code);
        if ($minimum <= 0 || !is_object($order) || empty($order->info)) {
            return true;
        }

        return static::getOrderValue($code, $order) + 0.005 >= $minimum;
    }

    /**
     * Order value relevant for the minimum, with or without shipping depending on the setting.
     *
     * @param string $code
     * @param object $order
     *
     * @return float
     */
    public static function getOrderValue($code, $order)
    {
        $total = isset($order->info['total']) ? (float)$order->info['total'] : 0.0;

        if (static::_constant($code, self::KEY_INCL_SHIPPING) === 'false') {
            $shipping = isset($order->info['shipping_cost']) ? (float)$order->info['shipping_cost'] : 0.0;
            $total   -= $shipping;
        }

        return $total;
    }

    /**
     * Customer-facing error message.
     *
     * @param string $code
     * @param object $order
     *
     * @return string
     */
    public static function getErrorMessage($code, $order)
    {
        $currency = is_object($order) && !empty($order->info['currency']) ? ' ' . $order->info['currency'] : '';
        $amount   = number_format(static::getMinimum($code), 2, ',', '.') . $currency;

        return sprintf(static::text('error'), $amount);
    }

    /**
     * @param string $code
     * @param string $key
     *
     * @return mixed|null
     */
    private static function _constant($code, $key)
    {
        $constant = 'MODULE_PAYMENT_' . strtoupper($code) . '_' . $key;

        return defined($constant) ? constant($constant) : null;
    }
}
