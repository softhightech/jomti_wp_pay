jQuery(function ($) {
    const $apiKeyInput = $('input[name="woocommerce_jomti_zazu_api_key"]');

    if ($apiKeyInput.length) {
        $apiKeyInput.attr('autocomplete', 'off');
        $apiKeyInput.attr('spellcheck', 'false');
    }
});
