<?php

namespace Mollie\Gambio\CustomFields\Providers;

use Mollie\BusinessLogic\PaymentMethod\Model\PaymentMethodConfig;
use Mollie\Gambio\Utility\MinOrderValue;
use Mollie\Gambio\Utility\PathProvider;

/**
 * Class CustomFieldsProvider
 *
 * @package Mollie\Gambio\CustomFields\Providers
 */
class CustomFieldsProvider
{
    const MAX_OVERVIEW_TEXT_LENGTH = 50;
    /**
     * @var string
     */
    protected $module;
    /**
     * @var string
     */
    protected $overviewTemplatePath;


    /**
     * CustomFieldsProvider constructor.
     *
     * @param string $module
     */
    public function __construct($module)
    {
        $this->module = $module;
        $this->overviewTemplatePath = PathProvider::getAdminTemplatePath('mollie_custom_overview.html', 'ConfigFields');
    }

    /**
     * Renders all custom fields inputs (used for edit value)
     *
     * @return string
     * @throws \Exception
     */
    public function renderAllCustomFields()
    {
        return $this->renderLogoEdit() .
            $this->renderMultiLangEdit() .
            $this->renderApiEdit() .
            $this->renderCountryZonesEdit() .
            $this->renderSurchargeTypeSelection() .
            $this->renderSurchargeEditFields();
    }

    /**
     * Renders all custom fields in method overview page (read only)
     * @return string
     * @throws \Exception
     */
    public function renderCustomOverviewFields()
    {
        return $this->renderLogoOverview() .
            $this->renderMultiLangFieldsOverview() .
            $this->renderApiOverview() .
            $this->renderCountryZonesOverview().
            $this->renderSurchargeTypeOverview() .
            $this->renderSurchargeFieldsOverview();
    }

    /**
     * Returns logo config overview
     *
     * @return string
     * @throws \Exception
     */
    protected function renderLogoOverview()
    {
        return mollie_render_template($this->overviewTemplatePath, $this->_formatOverviewData('LOGO'));
    }

    /**
     * Renders logo edit
     *
     * @return string
     */
    protected function renderLogoEdit()
    {
        $logoKey = $this->_formatKey('LOGO');

        return mollie_logo_upload($this->getConstantValue($logoKey), $logoKey);
    }

    /**
     * @return string
     * @throws \Exception
     */
    protected function renderMultiLangFieldsOverview()
    {
        $transactionDesc = !$this->isOrdersApi() ?
            mollie_render_template($this->overviewTemplatePath, $this->_formatOverviewData('TRANSACTION_DESCRIPTION')) :
            '';

        return mollie_render_template($this->overviewTemplatePath, $this->_formatOverviewData('CHECKOUT_NAME')) .
            mollie_render_template($this->overviewTemplatePath, $this->_formatOverviewData('CHECKOUT_DESCRIPTION')) .
            $transactionDesc;
    }

    /**
     * @return string
     * @throws \Exception
     */
    protected function renderMultiLangEdit()
    {
        $titleKey = $this->_formatKey('CHECKOUT_NAME');
        $descKey = $this->_formatKey('CHECKOUT_DESCRIPTION');
        $transactionDescKey = $this->_formatKey('TRANSACTION_DESCRIPTION');

        return mollie_multi_language_text($this->getConstantValue($titleKey), $titleKey) .
            mollie_multi_language_text($this->getConstantValue($descKey), $descKey) .
            mollie_multi_language_text($this->getConstantValue($transactionDescKey), $transactionDescKey);
    }

    /**
     * @return string
     * @throws \Exception
     */
    protected function renderApiOverview()
    {
        return mollie_render_template($this->overviewTemplatePath, $this->_formatOverviewData('API_METHOD'));
    }

    /**
     * @return string
     * @throws \Exception
     */
    protected function renderApiEdit()
    {
        $apiMethodKey = $this->_formatKey('API_METHOD');

        return mollie_api_select($this->getConstantValue($apiMethodKey), $apiMethodKey);
    }

    /**
     * @return string
     * @throws \Exception
     */
    protected function renderSurchargeTypeOverview()
    {
        return mollie_render_template($this->overviewTemplatePath, $this->_formatOverviewData('SURCHARGE_TYPE'));
    }

    /**
     * @return string
     * @throws \Exception
     */
    protected function renderSurchargeTypeSelection()
    {
        $apiMethodKey = $this->_formatKey('SURCHARGE_TYPE');

        return mollie_surcharge_type_select($this->getConstantValue($apiMethodKey), $apiMethodKey);
    }

    /**
     * @return string
     * @throws \Exception
     */
    protected function renderSurchargeFieldsOverview()
    {
        $surchargeFixedAmount = $this->_formatOverviewData('SURCHARGE_FIXED_AMOUNT');
        $surchargePercentage = $this->_formatOverviewData('SURCHARGE_PERCENTAGE');
        $surchargeLimit = $this->_formatOverviewData('SURCHARGE_LIMIT');

        return mollie_render_template($this->overviewTemplatePath, $surchargeFixedAmount) .
            mollie_render_template($this->overviewTemplatePath, $surchargePercentage) .
            mollie_render_template($this->overviewTemplatePath, $surchargeLimit);
    }

    /**
     * @return string
     * @throws \Exception
     */
    protected function renderSurchargeEditFields()
    {
        $surchargeFixedAmount = $this->_formatKey('SURCHARGE_FIXED_AMOUNT');
        $surchargePercentage = $this->_formatKey('SURCHARGE_PERCENTAGE');
        $surchargeLimit = $this->_formatKey('SURCHARGE_LIMIT');

        return mollie_input_number($this->getConstantValue($surchargeFixedAmount), $surchargeFixedAmount) .
            mollie_input_number($this->getConstantValue($surchargePercentage), $surchargePercentage, 100) .
            mollie_input_number($this->getConstantValue($surchargeLimit), $surchargeLimit);
    }

    /**
     * @return string
     * @throws \Exception
     */
    protected function renderCountryZonesOverview()
    {
        return mollie_render_template($this->overviewTemplatePath, $this->_formatOverviewData('ALLOWED_ZONES'));
    }

    /**
     * @return string
     * @throws \Exception
     */
    protected function renderCountryZonesEdit()
    {
        $zonesKey = $this->_formatKey('ALLOWED_ZONES');

        return mollie_multi_select_countries($this->getConstantValue($zonesKey), $zonesKey);
    }

    /**
     * @return string
     * @throws \Exception
     */
    protected function renderCaptureOverview()
    {
        return mollie_render_template($this->overviewTemplatePath, $this->_formatOverviewData('CAPTURE_OPTION'));
    }

    /**
     * @return string
     * @throws \Exception
     */
    protected function renderCaptureEdit()
    {
        $apiMethodKey = $this->_formatKey('CAPTURE_OPTION');

        return mollie_capture_select($this->getConstantValue($apiMethodKey), $apiMethodKey);
    }

    /**
     * Minimum order value inputs. Rendered for every Mollie method by Mollie_ConfigurationBoxContentView,
     * because some providers (Klarna, Billie, Alma) override renderAllCustomFields() without calling parent.
     *
     * @return string
     * @throws \Exception
     */
    public function renderMinOrderEditFields()
    {
        MinOrderValue::defineTexts($this->module);
        $valueKey    = $this->_formatKey(MinOrderValue::KEY_VALUE);
        $shippingKey = $this->_formatKey(MinOrderValue::KEY_INCL_SHIPPING);

        if (!defined($shippingKey)) {
            // Not yet stored: show the default (on) instead of an unchecked switch
            define($shippingKey, MinOrderValue::DEFAULT_INCL_SHIPPING);
        }

        return mollie_input_number($this->getConstantValue($valueKey), $valueKey) .
            mollie_switcher($shippingKey);
    }

    /**
     * @return string
     * @throws \Exception
     */
    public function renderMinOrderOverviewFields()
    {
        MinOrderValue::defineTexts($this->module);
        $value    = $this->_formatOverviewData(MinOrderValue::KEY_VALUE);
        $shipping = $this->_formatOverviewData(MinOrderValue::KEY_INCL_SHIPPING);

        $shipping['value'] = $shipping['value'] === 'false' ? MinOrderValue::text('no') : MinOrderValue::text('yes');

        return mollie_render_template($this->overviewTemplatePath, $value) .
            mollie_render_template($this->overviewTemplatePath, $shipping);
    }

    /**
     * @param string $key
     *
     * @return array|null[]
     */
    protected function _formatOverviewData($key)
    {
        $value = $this->getConstantValue($this->_formatKey($key));
        $value = strlen($value) > static::MAX_OVERVIEW_TEXT_LENGTH ?
            substr($value, 0, self::MAX_OVERVIEW_TEXT_LENGTH) . ' ...' : $value;

        return [
            'title' => $this->getConstantValue($this->_formatKey("{$key}_TITLE")),
            'value' => $value
        ];
    }

    /**
     * @return bool
     */
    protected function isOrdersApi()
    {
        return $this->getConstantValue($this->_formatKey('API_METHOD')) === PaymentMethodConfig::API_METHOD_ORDERS;
    }

    /**
     * @param string $key
     *
     * @return mixed|null
     */
    protected function getConstantValue($key)
    {
        return defined($key) ? @constant($key) : null;
    }

    /**
     * @param string $baseKey
     *
     * @return string
     */
    protected function _formatKey($baseKey)
    {
        return 'MODULE_PAYMENT_' . strtoupper($this->module) . '_' . $baseKey;
    }
}
