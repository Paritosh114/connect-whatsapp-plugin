/* Connect WhatsApp — admin settings interactions. */
(function ($) {
    'use strict';

    function msg($el, text, ok) {
        $el.text(text).css('color', ok ? '#1a7f37' : '#b32d2e');
    }

    // Test connection + load the account's numbers into a picker.
    $('#cwa-load-accounts').on('click', function () {
        var $btn = $(this),
            $out = $('#cwa-accounts-result');
        msg($out, 'Checking…', true);
        $btn.prop('disabled', true);
        $.post(CWA.ajax, {
            action: 'cwa_test_connection',
            nonce: CWA.nonce,
            base: $('#cwa_api_base').val(),
            token: $('#cwa_access_token').val()
        }).done(function (r) {
            $btn.prop('disabled', false);
            if (!r.success) { msg($out, (r.data && r.data.message) || 'Failed', false); return; }
            var accts = (r.data && r.data.accounts) || [];
            if (!accts.length) { msg($out, 'Connected, but no numbers found. Add/scan a number in Connect first.', false); return; }
            // Build a dropdown and swap it in for the text field.
            var $sel = $('<select name="cwa[instance_id]" class="regular-text"></select>');
            var current = $('#cwa_instance_id').val();
            accts.forEach(function (a) {
                var label = (a.name && a.name !== '.' ? a.name + ' — ' : '') + (a.phone || '').replace(/[:@].*$/, '');
                var $o = $('<option></option>').val(a.instance_id).text(label || a.instance_id);
                if (a.instance_id === current) { $o.prop('selected', true); }
                $sel.append($o);
            });
            $('#cwa_instance_id').replaceWith($sel.attr('id', 'cwa_instance_id'));
            msg($out, 'Connected — ' + accts.length + ' number(s) loaded. Pick one and save.', true);
        }).fail(function () {
            $btn.prop('disabled', false);
            msg($out, 'Request failed.', false);
        });
    });

    // Send a test message to the admin number.
    $('#cwa-send-test').on('click', function () {
        var $btn = $(this),
            $out = $('#cwa-send-result'),
            to = $('#cwa_admin_number').val();
        if (!to) { msg($out, 'Enter a number first.', false); return; }
        msg($out, 'Sending…', true);
        $btn.prop('disabled', true);
        $.post(CWA.ajax, { action: 'cwa_test_send', nonce: CWA.nonce, to: to })
            .done(function (r) {
                $btn.prop('disabled', false);
                msg($out, r.success ? 'Sent! Check WhatsApp.' : ((r.data && r.data.message) || 'Failed'), !!r.success);
            })
            .fail(function () { $btn.prop('disabled', false); msg($out, 'Request failed.', false); });
    });

    // Backfill: push all existing WooCommerce customers to Connect.
    $('#cwa-sync-all').on('click', function () {
        var $btn = $(this),
            $out = $('#cwa-sync-result');
        msg($out, 'Syncing… this can take a moment.', true);
        $btn.prop('disabled', true);
        $.post(CWA.ajax, { action: 'cwa_sync_all', nonce: CWA.nonce })
            .done(function (r) {
                $btn.prop('disabled', false);
                if (!r.success) { msg($out, (r.data && r.data.message) || 'Failed', false); return; }
                var d = r.data || {};
                var txt = 'Done — ' + (d.customers || 0) + ' customer(s) from ' + (d.orders_scanned || 0) +
                          ' order(s): ' + (d.created || 0) + ' new, ' + (d.updated || 0) + ' updated.';
                if (d.errors && d.errors.length) { txt += ' (' + d.errors.length + ' error[s])'; }
                msg($out, txt, true);
            })
            .fail(function () { $btn.prop('disabled', false); msg($out, 'Request failed.', false); });
    });
})(jQuery);
