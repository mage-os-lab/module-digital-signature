/**
 * Mixin on Magento_Checkout/js/view/payment/default: attaches the signature
 * opt-in choice to the payment extension_attributes sent with place-order,
 * so it reaches the server atomically with order creation (see
 * etc/extension_attributes.xml and PaymentSignaturePreferenceApplier).
 * Applies to every payment method renderer that extends default.js and
 * calls this._super() from its own getData(), which covers checkmo,
 * banktransfer and the others used on this storefront.
 */
define(['jquery', 'MageOS_DigitalSignature/js/model/signature-preference'], function ($, signaturePreference) {
    'use strict';

    return function (Default) {
        return Default.extend({
            /**
             * @returns {Object}
             */
            getData: function () {
                var result = this._super(),
                    requested = signaturePreference.requested();

                if (requested !== null) {
                    result.extension_attributes = $.extend(true, result.extension_attributes || {}, {
                        digitalsignature_requested: requested ? 1 : 0
                    });
                }

                return result;
            }
        });
    };
});
