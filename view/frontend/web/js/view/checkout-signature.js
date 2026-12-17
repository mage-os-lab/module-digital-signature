/**
 * KO component for the one-page checkout (Luma): signature opt-in checkbox in the
 * payment step. The config (mandatory/requested/url/formKey/label/note) is
 * injected server-side by LayoutProcessorPlugin.
 *
 * The choice is persisted two ways:
 * - asynchronously, via the same AJAX endpoint as cart/minicart (SetRequested),
 *   so it survives if the customer reloads or goes back to the cart;
 * - authoritatively, mirrored into the signature-preference shared model, read
 *   by payment-default-signature-mixin and sent as a payment extension attribute
 *   with the place-order request itself. This second path is what order creation
 *   actually relies on: it travels in the same request that creates the order, so
 *   it cannot race with it the way the async AJAX save could.
 *
 * For mandatory templates the checkbox is pre-selected but deselectable:
 * if the user unchecks it, a validator registered on place order blocks
 * order completion (mandatory consent, Terms & Conditions style).
 */
define([
    'uiComponent',
    'jquery',
    'Magento_Checkout/js/model/payment/additional-validators',
    'Magento_Ui/js/modal/alert',
    'mage/translate',
    'MageOS_DigitalSignature/js/model/signature-preference'
], function (Component, $, additionalValidators, alert, $t, signaturePreference) {
    'use strict';

    return Component.extend({
        defaults: {
            template: 'MageOS_DigitalSignature/checkout/signature',
            mandatory: false,
            requested: false,
            url: '',
            formKey: '',
            label: '',
            note: ''
        },

        /** @returns {exports} */
        initObservable: function () {
            this._super().observe(['requested', 'saving', 'statusText']);

            return this;
        },

        /** @returns {exports} */
        initialize: function () {
            this._super();
            additionalValidators.registerValidator(this);

            // Authoritative value for order placement (see module doc above).
            signaturePreference.requested(this.requested());
            this.requested.subscribe(function (value) {
                signaturePreference.requested(value);
            });

            return this;
        },

        /**
         * Blocks the place order if the signature is mandatory but not accepted.
         *
         * @returns {Boolean}
         */
        validate: function () {
            if (this.mandatory && !this.requested()) {
                alert({
                    content: $t('You must accept the digital signature of the contract to proceed.')
                });

                return false;
            }

            return true;
        },

        /**
         * Persists the choice on the quote (for optional templates; for mandatory
         * ones the document is generated server-side regardless). This is a
         * best-effort save for persistence across page reloads; it is not what
         * order placement relies on (see module doc above).
         */
        toggle: function () {
            var previousRequested = !this.requested(),
                valueBeingSaved = this.requested(),
                self = this;

            if (!this.url) {
                return true;
            }

            this.saving(true);
            this.statusText($t('Saving...'));

            $.ajax({
                url: this.url,
                type: 'POST',
                dataType: 'json',
                data: {
                    requested: valueBeingSaved ? 1 : 0,
                    form_key: this.formKey
                },
                showLoader: false
            }).done(function () {
                if (self.mandatory && !self.requested()) {
                    self.statusText($t('Warning: the signature is still required to complete the order.'));

                    return;
                }
                self.statusText($t('Preference saved.'));
                setTimeout(function () {
                    self.statusText('');
                }, 2000);
            }).fail(function () {
                self.requested(previousRequested);
                self.statusText('');
                alert({
                    content: $t('We couldn\'t save your preference. Please try again.')
                });
            }).always(function () {
                self.saving(false);
            });

            return true;
        }
    });
});
