<?php
/**
 * Aviso de recomendação do plugin gratuito de antifraude do WooCommerce.
 *
 * @var string $notice_id Identificador do aviso (data-dismissible).
 * @var string $action    Ação AJAX de dispensa.
 * @var string $nonce     Nonce de dispensa.
 */

if (! defined('ABSPATH')) {
    exit;
}
?>
<div class="notice notice-warning is-dismissible lkn-rede-notice lkn-rede-notice--fraud lkn-fraud-notice"
    data-dismissible="<?php echo esc_attr($notice_id); ?>"
    data-action="<?php echo esc_attr($action); ?>"
    data-nonce="<?php echo esc_attr($nonce); ?>">
    <div class="lkn-rede-notice__content">
        <p>
            <strong><?php esc_html_e('Recommendation:', 'woo-rede'); ?></strong>
            <?php esc_html_e('Install the free fraud prevention plugin for WooCommerce and increase the security of your orders.', 'woo-rede'); ?>
            <a href="https://wordpress.org/plugins/fraud-and-scam-detection-for-woocommerce/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Download', 'woo-rede'); ?></a>
        </p>
    </div>
    <button type="button" class="notice-dismiss">
        <span class="screen-reader-text"><?php esc_html_e('Dismiss this notice.', 'woo-rede'); ?></span>
    </button>
</div>
