/* global jQuery, ajaxurl */
jQuery(function($) {
    'use strict';

    // WordPress hides the notice when its X is clicked; also remember it.
    $(document).on('click', '.atlantis-vm-welcome .notice-dismiss', function() {
        const $notice = $(this).closest('.atlantis-vm-welcome');
        $.post(typeof ajaxurl !== 'undefined' ? ajaxurl : 'admin-ajax.php', {
            action: 'atlantis_vm_dismiss_welcome',
            nonce: $notice.data('nonce')
        });
    });
});
