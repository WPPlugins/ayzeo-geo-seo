jQuery(document).ready(function($) {
    $(document).on('click', '.ayzeo-scan-link', function(e) {
        e.preventDefault();
        var $link = $(this);
        var url = $link.data('url');
        $link.text('Scanning...');
        $.ajax({
            url: ayzeo_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'ayzeo_scan_post',
                url: url,
                nonce: ayzeo_ajax.nonce
            },
            success: function(response) {
                if (response.success) {
                    // Redirect to plugin dashboard to show the result
                    window.location.href = ayzeo_ajax.admin_url + 'admin.php?page=ayzeo-dashboard';
                } else {
                    alert('Ayzeo scan failed: ' + response.data.message);
                }
            },
            error: function() {
                alert('Connection error. Please try again.');
            },
            complete: function() {
                $link.text('Scan with Ayzeo');
            }
        });
    });
}); 