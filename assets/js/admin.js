/**
 * RapidCatalog for WooCommerce — Admin JS
 *
 * Handles settings save, product generation AJAX, and progress polling.
 */
(function ($) {
    'use strict';

    const $settingsForm   = $('#rapidcatalog-settings-form');
    const $saveBtn        = $('#rapidcatalog-save-btn');
    const $generateBtn    = $('#rapidcatalog-generate-btn');
    const $cancelBtn      = $('#rapidcatalog-cancel-btn');
    const $progressSection = $('#rapidcatalog-progress-section');
    const $progressBar    = $('#rapidcatalog-progress-bar');
    const $progressText   = $('#rapidcatalog-progress-text');
    const $progressInfo   = $('#rapidcatalog-progress-info');
    const $statusMessage  = $('#rapidcatalog-status-message');

    // ── Save Settings ────────────────────────────────────────────────────────
    $settingsForm.on('submit', function (e) {
        e.preventDefault();

        const formData = new FormData(this);
        formData.append('action', 'rapidcatalog_save_settings');
        formData.append('nonce', rapidcatalogAdmin.nonce);

        $saveBtn.prop('disabled', true).text(rapidcatalogAdmin.i18n.saving);

        $.ajax({
            url: rapidcatalogAdmin.ajax_url,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function (response) {
                showStatus(
                    response.success ? 'success' : 'error',
                    response.data?.message || rapidcatalogAdmin.i18n.error
                );
            },
            error: function () {
                showStatus('error', rapidcatalogAdmin.i18n.error);
            },
            complete: function () {
                $saveBtn.prop('disabled', false).text('Save Settings');
            },
        });
    });

    // ── Generate Products ────────────────────────────────────────────────────
    $generateBtn.on('click', function () {
        if (!confirm(rapidcatalogAdmin.i18n.confirm)) {
            return;
        }

        $generateBtn.prop('disabled', true);
        $cancelBtn.show();
        $progressSection.show();
        updateProgress(0, 0, 0);

        $.ajax({
            url: rapidcatalogAdmin.ajax_url,
            type: 'POST',
            data: {
                action: 'rapidcatalog_generate',
                nonce: rapidcatalogAdmin.nonce,
            },
            success: function (response) {
                if (response.success) {
                    showStatus('info', response.data.message);
                    startPolling();
                } else {
                    showStatus('error', response.data?.message || rapidcatalogAdmin.i18n.error);
                    resetUI();
                }
            },
            error: function () {
                showStatus('error', rapidcatalogAdmin.i18n.error);
                resetUI();
            },
        });
    });

    // ── Cancel Generation ────────────────────────────────────────────────────
    $cancelBtn.on('click', function () {
        $.ajax({
            url: rapidcatalogAdmin.ajax_url,
            type: 'POST',
            data: {
                action: 'rapidcatalog_cancel',
                nonce: rapidcatalogAdmin.nonce,
            },
            success: function (response) {
                showStatus('warning', response.data?.message || rapidcatalogAdmin.i18n.cancelled);
                stopPolling();
                resetUI();
            },
        });
    });

    // ── Progress Polling (sequential — each poll also processes a batch) ────
    let polling = false;

    function startPolling() {
        if (polling) return;
        polling = true;
        pollNext();
    }

    function pollNext() {
        if (!polling) return;

        $.ajax({
            url: rapidcatalogAdmin.ajax_url,
            type: 'POST',
            data: {
                action: 'rapidcatalog_progress',
                nonce: rapidcatalogAdmin.nonce,
            },
            timeout: 120000, // 2 min timeout — batch processing can be slow
            success: function (response) {
                if (!response.success) return;

                const data  = response.data;
                const total = data.total || 0;
                const done  = data.completed || 0;
                const pct   = total > 0 ? Math.round((done / total) * 100) : 0;

                updateProgress(pct, done, total);

                if (data.status === 'complete') {
                    stopPolling();
                    showStatus('success', rapidcatalogAdmin.i18n.complete + ` (${done} products created)`);
                    resetUI();
                    return;
                }

                // Schedule next poll after a short delay.
                setTimeout(pollNext, 1000);
            },
            error: function () {
                // Retry after a longer delay on error.
                setTimeout(pollNext, 3000);
            },
        });
    }

    function stopPolling() {
        polling = false;
    }

    function updateProgress(pct, done, total) {
        $progressBar.css('width', pct + '%');
        $progressText.text(pct + '%');
        $progressInfo.text(`${done} / ${total} products generated`);
    }

    function resetUI() {
        $generateBtn.prop('disabled', false);
        $cancelBtn.hide();
    }

    function showStatus(type, message) {
        const typeClass = {
            success: 'rapidcatalog-status-success',
            error:   'rapidcatalog-status-error',
            warning: 'rapidcatalog-status-warning',
            info:    'rapidcatalog-status-info',
        };

        $statusMessage
            .attr('class', 'rapidcatalog-status-message ' + (typeClass[type] || ''))
            .html(message)
            .show();

        // Auto-hide after 8 seconds for non-error.
        if (type !== 'error') {
            setTimeout(function () {
                $statusMessage.fadeOut(300);
            }, 8000);
        }
    }

    // ── Check if generation is already running on page load ──────────────────
    $(function () {
        $.ajax({
            url: rapidcatalogAdmin.ajax_url,
            type: 'POST',
            data: {
                action: 'rapidcatalog_progress',
                nonce: rapidcatalogAdmin.nonce,
            },
            success: function (response) {
                if (response.success && response.data.status === 'running') {
                    const data = response.data;
                    const pct  = data.total > 0 ? Math.round((data.completed / data.total) * 100) : 0;

                    $generateBtn.prop('disabled', true);
                    $cancelBtn.show();
                    $progressSection.show();
                    updateProgress(pct, data.completed, data.total);
                    startPolling();
                }
            },
        });
    });

})(jQuery);
