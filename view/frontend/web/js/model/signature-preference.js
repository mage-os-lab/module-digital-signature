/**
 * Shared, singleton holder for the current state of the signature opt-in
 * checkbox (checkout-signature.js). Read by payment-default-signature-mixin
 * so the choice travels as a payment extension attribute in the same
 * request that places the order, instead of depending on the separate
 * async save (SetRequested) having already landed on the quote.
 *
 * null = no applicable signature template on this quote: nothing is sent,
 * no behavior change for orders unrelated to this module.
 */
define(['ko'], function (ko) {
    'use strict';

    return {
        requested: ko.observable(null)
    };
});
