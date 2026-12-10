<?php

namespace Lknwoo\IntegrationRedeForWoocommerce\Admin;

use Lknwoo\IntegrationRedeForWoocommerce\Includes\LknIntegrationRedeForWoocommerceHelper;

/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://linknacional.com.br
 * @since      1.0.0
 *
 * @package    LknIntegrationRedeForWoocommerce
 * @subpackage LknIntegrationRedeForWoocommerce/admin
 */

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    LknIntegrationRedeForWoocommerce
 * @subpackage LknIntegrationRedeForWoocommerce/admin
 * @author     Link Nacional <contato@linknacional.com>
 */
final class LknIntegrationRedeForWoocommerceAdmin
{
    /**
     * The ID of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $plugin_name    The ID of this plugin.
     */
    private $plugin_name;

    /**
     * The version of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $version    The current version of this plugin.
     */
    private $version;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     * @param      string    $plugin_name       The name of this plugin.
     * @param      string    $version    The version of this plugin.
     */
    public function __construct($plugin_name, $version)
    {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
    }

    /**
     * Register the stylesheets for the admin area.
     *
     * @since    1.0.0
     */
    public function enqueue_styles(): void
    {
        // Cache-bust por filemtime: o CSS do admin muda sem bump de versão
        // (ex.: ajustes do bloco de MCC), e o ?ver fixo faria o navegador
        // continuar usando a folha antiga. Mesmo padrão do layout JS.
        $admin_css_path = plugin_dir_path(__FILE__) . 'css/lkn-integration-rede-for-woocommerce-admin.css';
        $admin_css_ver  = $this->version . '.' . (file_exists($admin_css_path) ? filemtime($admin_css_path) : '0');

        wp_enqueue_style($this->plugin_name, plugin_dir_url(__FILE__) . 'css/lkn-integration-rede-for-woocommerce-admin.css', array(), $admin_css_ver, 'all');
    }

    /**
     * Register the JavaScript for the admin area.
     *
     * @since    1.0.0
     */
    public function enqueue_scripts(): void
    {
        // Dependência de exibição dos campos PRO (reais e fakes).
        wp_enqueue_script('lknIntegrationRedeForWoocommerceProInstallments', plugin_dir_url(__FILE__) . 'js/lkn-integration-rede-for-woocommerce-admin-pro-installments.js', array('jquery'), $this->version, false);

        wp_localize_script('lknIntegrationRedeForWoocommerceProInstallments', 'lknPhpProFieldsVariables', array(
            'becomePRO' => __('PRO', 'woo-rede'),
            'fakeProNotice' => __('The features marked with the PRO badge are a preview in the free plan. You can adjust them freely to explore them, but they only take effect with an active PRO license.', 'woo-rede'),
        ));

        // Cache-bust por filemtime: a lista de gateways fica no JS e precisa
        // acompanhar mudanças sem depender de bump da versão do plugin.
        $admin_js_path = plugin_dir_path(__FILE__) . 'js/lkn-integration-rede-for-woocommerce-admin.js';
        $admin_js_ver  = $this->version . '.' . (file_exists($admin_js_path) ? filemtime($admin_js_path) : '0');
        wp_enqueue_script($this->plugin_name, plugin_dir_url(__FILE__) . 'js/lkn-integration-rede-for-woocommerce-admin.js', array('jquery'), $admin_js_ver, false);

        // Localize the script with custom data
        wp_localize_script($this->plugin_name, 'lknPhpVariables', array(
            'plugin_slug' => 'invoice-payment-for-woocommerce',
            'install_nonce' => wp_create_nonce('install-plugin_invoice-payment-for-woocommerce'),
            'invoice_plugin_installed' => is_plugin_active('invoice-payment-for-woocommerce/invoice-payment-for-woocommerce.php'),
            'isProActive' => is_plugin_active('rede-for-woocommerce-pro/rede-for-woocommerce-pro.php'),
            'isProLicenseValid' => LknIntegrationRedeForWoocommerceHelper::isProLicenseValid(),
            'whatsapp_number' => LKN_WC_REDE_WPP_NUMBER,
            'site_url' => get_site_url(),
        ));

        $gateways = array(
            'rede_google_pay',
            'rede_apple_pay',
            'rede_credit',
            'rede_debit',
            'rede_pix',
            'integration_rede_pix'
        );

        $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
        $tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : '';
        $section = isset($_GET['section']) ? sanitize_text_field(wp_unslash($_GET['section'])) : '';

        $versions = __('Plugin Rede API v', 'woo-rede') . INTEGRATION_REDE_FOR_WOOCOMMERCE_VERSION . ' | ' . __('PRO v', 'woo-rede') . 2.1;
        if (defined('REDE_FOR_WOOCOMMERCE_PRO_VERSION')) {
            $versions = __('Plugin Rede API v', 'woo-rede') . INTEGRATION_REDE_FOR_WOOCOMMERCE_VERSION . ' | ' . __('PRO v', 'woo-rede') . REDE_FOR_WOOCOMMERCE_PRO_VERSION;
        }

        if (isset($_GET['section']) && sanitize_text_field(wp_unslash($_GET['section'])) === 'integration_rede_pix') {
            wp_enqueue_script(
                $this->plugin_name . '-pix-settings',
                plugin_dir_url(__FILE__) . 'js/lkn-integration-rede-for-woocommerce-pix-settings.js',
                array('jquery'),
                $this->version,
                false
            );
        }

        if (isset($_GET['section']) && in_array(sanitize_text_field(wp_unslash($_GET['section'])), $gateways, true)) {
            wp_enqueue_script(
                $this->plugin_name . '-plugin-rate',
                plugin_dir_url(__FILE__) . 'js/lkn-integration-rede-for-woocommerce-plugin-rate.js',
                array('jquery'),
                $this->version,
                false
            );
        }

        if ('wc-settings' === $page && 'checkout' === $tab && in_array($section, $gateways, true)) {
            wp_enqueue_script('lknIntegrationRedeForWoocommerceAdminClearLogsButton', plugin_dir_url(__FILE__) . 'js/lkn-integration-rede-for-woocommerce-admin-clear-logs-button.js', array('jquery'), $this->version, false);
            // Botão "Validar licença" do bloco PRO falso: nasce cinza e só habilita
            // quando o campo de licença tem conteúdo. Sem isso o lojista vê o recurso
            // e não consegue usar — o botão sai com disabled no HTML e sem handler.
            $validate_js_path = plugin_dir_path(__FILE__) . 'js/lkn-integration-rede-for-woocommerce-validate-license.js';
            $validate_js_ver  = $this->version . '.' . (file_exists($validate_js_path) ? filemtime($validate_js_path) : '0');
            wp_enqueue_script('lknIntegrationRedeForWoocommerceValidateLicense', plugin_dir_url(__FILE__) . 'js/lkn-integration-rede-for-woocommerce-validate-license.js', array('jquery'), $validate_js_ver, true);
            wp_localize_script('lknIntegrationRedeForWoocommerceValidateLicense', 'lknRedeValidateLicense', array(
                'root' => esc_url_raw(rest_url()),
                'nonce' => wp_create_nonce('wp_rest'),
                'messages' => array(
                    'validating' => __('Validando...', 'woo-rede'),
                    'success' => __('Licença validada com sucesso!', 'woo-rede'),
                    'error' => __('Licença inválida ou expirada!', 'woo-rede'),
                    'empty' => __('Informe a licença.', 'woo-rede'),
                    'offline' => __('Não foi possível validar agora. Tente novamente.', 'woo-rede'),
                ),
            ));
            // Cache-bust por filemtime: garante que alterações no JS do layout (ex.: preview
            // do template compacto) carreguem sem depender de bump da versão do plugin.
            $layout_js_path = plugin_dir_path(__FILE__) . 'js/lkn-integration-rede-for-woocommerce-settings-layout.js';
            $layout_js_ver  = $this->version . '.' . (file_exists($layout_js_path) ? filemtime($layout_js_path) : '0');
            wp_enqueue_script('lknIntegrationRedeForWoocommerceSettingsLayoutScript', plugin_dir_url(__FILE__) . 'js/lkn-integration-rede-for-woocommerce-settings-layout.js', array('jquery'), $layout_js_ver, false);
            // Lightbox nativo do WordPress (Thickbox) para ampliar as imagens do layout.
            wp_enqueue_script('thickbox');
            wp_enqueue_style('thickbox');
            $rede_tb_css = plugin_dir_path(__FILE__) . 'css/lkn-rede-lightbox.css';
            wp_enqueue_style('lkn-rede-lightbox', plugin_dir_url(__FILE__) . 'css/lkn-rede-lightbox.css', array('thickbox'), $this->version . '.' . (file_exists($rede_tb_css) ? filemtime($rede_tb_css) : '0'));
            $rede_tb_js = plugin_dir_path(__FILE__) . 'js/lkn-rede-lightbox.js';
            wp_enqueue_script('lkn-rede-lightbox', plugin_dir_url(__FILE__) . 'js/lkn-rede-lightbox.js', array('thickbox'), $this->version . '.' . (file_exists($rede_tb_js) ? filemtime($rede_tb_js) : '0'), true);
            // Editor visual da seção "Fields" (preview + lápis de label/placeholder).
            $fields_preview_js_path = plugin_dir_path(__FILE__) . 'js/lkn-integration-rede-for-woocommerce-fields-preview.js';
            $fields_preview_js_ver  = $this->version . '.' . (file_exists($fields_preview_js_path) ? filemtime($fields_preview_js_path) : '0');
            wp_enqueue_script('lknRedeFieldsPreview', plugin_dir_url(__FILE__) . 'js/lkn-integration-rede-for-woocommerce-fields-preview.js', array(), $fields_preview_js_ver, true);

            $fields_preview_css_path = plugin_dir_path(__FILE__) . 'css/lkn-integration-rede-for-woocommerce-fields-preview.css';
            $fields_preview_css_ver  = $this->version . '.' . (file_exists($fields_preview_css_path) ? filemtime($fields_preview_css_path) : '0');
            wp_enqueue_style('lknRedeFieldsPreviewStyle', plugin_dir_url(__FILE__) . 'css/lkn-integration-rede-for-woocommerce-fields-preview.css', array(), $fields_preview_css_ver);

            // CSS reais do checkout (para o preview ficar fiel ao front).
            $rede_public_css = plugin_dir_url(__FILE__) . '../Public/css/';
            wp_enqueue_style('lknRedeFieldsPreviewCard', $rede_public_css . 'card.css', array(), $this->version);
            wp_enqueue_style('lknRedeFieldsPreviewSelect', $rede_public_css . 'lknIntegrationRedeForWoocommerceSelectStyle.css', array(), $this->version);
            wp_enqueue_style('lknRedeFieldsPreviewShortcode', $rede_public_css . 'rede/LknIntegrationRedeForWoocommerceCardShortcode.css', array(), $this->version);
            wp_enqueue_style('lknRedeFieldsPreviewModern', $rede_public_css . 'rede/LknIntegrationRedeForWoocommerceModernTemplate.css', array(), $this->version);
            wp_enqueue_style('lknRedeFieldsPreviewCompact', $rede_public_css . 'rede/LknIntegrationRedeForWoocommerceCompactTemplate.css', array(), $this->version);
            $admin_card_js_path = plugin_dir_path(__FILE__) . 'js/lkn-integration-rede-for-woocommerce-admin-card.js';
            $admin_card_js_ver  = $this->version . '.' . (file_exists($admin_card_js_path) ? filemtime($admin_card_js_path) : '0');
            wp_enqueue_script('lknIntegrationRedeForWoocommerceCard', plugin_dir_url(__FILE__) . 'js/lkn-integration-rede-for-woocommerce-admin-card.js', array('jquery'), $admin_card_js_ver, false);
            wc_get_template(
                'adminCard/adminSettingsCard.php',
                array(
                    'backgrounds' => array(
                        'right' => plugin_dir_url(__FILE__) . 'images/backgroundCardRight.svg',
                        'left' => plugin_dir_url(__FILE__) . 'images/backgroundCardLeft.svg'
                    ),
                    'logo' => plugin_dir_url(__FILE__) . 'images/linkNacionalLogo.webp',
                    'stars' => plugin_dir_url(__FILE__) . 'images/stars.svg',
                    'whatsapp' => plugin_dir_url(__FILE__) . 'images/whatsapp.svg',
                    'telegram' => plugin_dir_url(__FILE__) . 'images/telegram.svg',
                    'versions' => $versions

                ),
                'woocommerce/adminSettingsCard/',
                plugin_dir_path(__FILE__) . '../Includes/templates/'
            );
            wp_localize_script('lknIntegrationRedeForWoocommerceAdminClearLogsButton', 'lknWcRedeTranslations', array(
                'clearLogs' => __('Clear Logs', 'woo-rede'),
                'sendConfigs' => __('Wordpress Support', 'woo-rede'),
                'alertText' => __('Do you really want to delete all order logs?', 'woo-rede')
            ));
            wp_localize_script('lknIntegrationRedeForWoocommerceSettingsLayoutScript', 'lknWcRedeLayoutSettings', array(
                // Previews do layout por tipo de checkout: no checkout em Blocos
                // (Gutenberg) e no Shortcode/Clássico as telas do cartão são
                // diferentes, então cada um recebe o seu conjunto de imagens.
                // O template "basic" (padrão) usa a imagem *-default-version.
                'blocks' => array(
                    'basic'   => plugin_dir_url(__FILE__) . 'images/gutenberg-default-version.png',
                    'modern'  => plugin_dir_url(__FILE__) . 'images/gutenberg-modern-version.png',
                    'compact' => plugin_dir_url(__FILE__) . 'images/gutenberg-compact-version.png',
                ),
                'classic' => array(
                    'basic'   => plugin_dir_url(__FILE__) . 'images/shortcode-default-version.png',
                    'modern'  => plugin_dir_url(__FILE__) . 'images/shortcode-modern-version.png',
                    'compact' => plugin_dir_url(__FILE__) . 'images/shortcode-compact-version.png',
                ),
            ));

            $gateway_settings = get_option('woocommerce_' . $section . '_settings', array());
            wp_localize_script('lknIntegrationRedeForWoocommerceSettingsLayoutScript', 'lknWcRedeTranslationsInput', array(
                'analytics_url' => admin_url('admin.php?page=wc-admin&path=%2Fanalytics%2Frede-transactions'),
                'gateway_settings' => $gateway_settings,
                'whatsapp_number' => LKN_WC_REDE_WPP_NUMBER,
                'site_domain' => home_url(),
                'gateway_id' => $section,
                'version_free' => defined('INTEGRATION_REDE_FOR_WOOCOMMERCE_VERSION') ? INTEGRATION_REDE_FOR_WOOCOMMERCE_VERSION : 'N/A',
                'version_pro' => defined('REDE_FOR_WOOCOMMERCE_PRO_VERSION') ? REDE_FOR_WOOCOMMERCE_PRO_VERSION : 'N/A',
                'endpointStatus' => get_option('lknRedeForWoocommerceProEndpointStatus', false)
            ));
        }

        if ('wc-settings' === $page && 'checkout' === $tab && $section === 'rede_google_pay' && in_array($section, $gateways, true)) {
            // Registrar script para geração de chaves Google Pay
            wp_enqueue_script( 
                $this->plugin_name . '-keys', 
                plugin_dir_url( __FILE__ ) . 'js/LknRedeForWoocommerceProKeys.js', 
                array('jquery'), 
                $this->version, 
                false 
            );
            
            // Localizar variáveis AJAX para o script de chaves
            wp_localize_script($this->plugin_name . '-keys', 'lkn_keys_ajax', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('lkn_keys_ajax_nonce'),
                'translations' => array(
                    'generating' => __('Generating...', 'woo-rede'),
                    'generate_new_keys' => __('Generate New Keys', 'woo-rede'),
                    'success_message' => __('New keys generated successfully!', 'woo-rede'),
                    'error_message' => __('Error generating new keys.', 'woo-rede'),
                    'communication_error' => __('Communication error with the server.', 'woo-rede')
                ),
            ));
        }
    }

    /**
     * Add bulk actions for WooCommerce orders page
     *
     * @since    1.0.0
     */
    public function add_bulk_order_actions($bulk_actions)
    {
        // Só adiciona a ação de exportação se a licença PRO estiver válida
        if (LknIntegrationRedeForWoocommerceHelper::isProLicenseValid()) {
            $bulk_actions['export_rede_xls'] = __('Rede Orders Spreadsheet', 'woo-rede');
        }
        
        return $bulk_actions;
    }

    /**
     * Handle bulk action for export orders to XLS
     *
     * @since    1.0.0
     */
    public function handle_bulk_export_rede_xls($redirect_to, $action, $order_ids)
    {
        if ($action !== 'export_rede_xls') {
            return $redirect_to;
        }

        if (empty($order_ids)) {
            return $redirect_to;
        }

        // Verificar se a licença PRO está válida
        if (!LknIntegrationRedeForWoocommerceHelper::isProLicenseValid()) {
            wp_die(esc_html__('This feature requires the Rede PRO plugin to be active with a valid license.', 'woo-rede'));
        }

        // Check user permissions
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You do not have permission to export orders.', 'woo-rede'));
        }

        // Generate XLS file
        $this->export_orders_to_xls($order_ids);

        return $redirect_to;
    }

    /**
     * Export orders to XLS format
     *
     * @since    1.0.0
     */
    private function export_orders_to_xls($order_ids)
    {
        // Set content type for Excel download  
        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="exportacao_rede_' . gmdate('Y-m-d_H-i-s') . '.xls"');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');

        // Output UTF-8 BOM for proper character encoding in Excel
        echo "\xEF\xBB\xBF";

        // Generate CSV content that Excel will interpret as XLS
        $this->generate_xls_content($order_ids);

        exit;
    }

    /**
     * Generate XLS content for orders - Sistema completo do zero
     *
     * @since    1.0.0
     */
    private function generate_xls_content($order_ids)
    {
        // CSV delimiter
        $delimiter = "\t"; // Tab delimiter works better with Excel

        // ===== PRIMEIRO PASSO: DESCOBRIR O NÚMERO MÁXIMO DE PRODUTOS =====
        $max_products = $this->get_max_products_in_orders($order_ids);

        // ===== DEFINIÇÃO COMPLETA DE COLUNAS =====
        $column_definitions = array(
            // 1. DADOS BÁSICOS DO PEDIDO (4 campos)
            array('header' => __('Order ID', 'woo-rede'), 'source' => 'order', 'field' => 'id'),
            array('header' => __('Order Date', 'woo-rede'), 'source' => 'order', 'field' => 'date_created'),
            array('header' => __('Order Status', 'woo-rede'), 'source' => 'order', 'field' => 'status'),
            array('header' => __('Payment Method', 'woo-rede'), 'source' => 'order', 'field' => 'payment_method_title'),
            
            // 2. DADOS DO CLIENTE (5 campos)
            array('header' => __('Customer Name', 'woo-rede'), 'source' => 'order', 'field' => 'billing_name'),
            array('header' => __('Customer Email', 'woo-rede'), 'source' => 'order', 'field' => 'billing_email'),
            array('header' => __('Customer Phone', 'woo-rede'), 'source' => 'order', 'field' => 'billing_phone'),
            array('header' => 'CPF/CNPJ', 'source' => 'order', 'field' => 'billing_document'),
            array('header' => __('Person Type', 'woo-rede'), 'source' => 'meta', 'meta_key' => '_billing_persontype', 'format' => 'person_type'),
            
            // 3. DADOS GATEWAY/CARTÃO (5 campos)
            array('header' => __('Masked Card', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'gateway.masked', 'meta_key' => 'lkn_rede_gateway_masked'),
            array('header' => __('Card Type', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'gateway.type', 'meta_key' => 'lkn_rede_gateway_type', 'format' => 'gateway_type'),
            array('header' => __('Card Brand', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'gateway.brand', 'meta_key' => 'lkn_rede_gateway_brand'),
            array('header' => __('Expiry', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'gateway.expiry', 'meta_key' => 'lkn_rede_gateway_expiry'),
            array('header' => __('Cardholder', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'gateway.holder_name', 'meta_key' => '_wc_rede_transaction_holder'),
            
            // 4. DADOS TRANSAÇÃO (8 campos)
            array('header' => 'TID', 'source' => 'toon', 'toon_path' => 'transaction.tid', 'meta_key' => '_wc_rede_transaction_id'),
            array('header' => 'NSU', 'source' => 'toon', 'toon_path' => 'transaction.nsu', 'meta_key' => '_wc_rede_transaction_nsu'),
            array('header' => __('Authorization Code', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'transaction.authorization_code', 'meta_key' => '_wc_rede_transaction_authorization_code'),
            array('header' => __('Capture', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'transaction.capture', 'meta_key' => 'lkn_rede_transaction_capture', 'format' => 'yes_no'),
            array('header' => __('Recurring', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'transaction.recurrent', 'meta_key' => 'lkn_rede_transaction_recurrent', 'format' => 'yes_no'),
            array('header' => __('3DS Authentication', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'transaction.3ds_auth', 'meta_key' => 'lkn_rede_transaction_3ds_auth', 'format' => 'yes_no'),
            array('header' => __('Installments', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'transaction.installments', 'meta_key' => '_wc_rede_installments'),
            array('header' => __('Installment Amount', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'transaction.installment_amount', 'meta_key' => 'lkn_rede_transaction_installment_amount'),
            
            // 5. VALORES (5 campos)
            array('header' => __('Transaction Total', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'amounts.total', 'meta_key' => '_wc_rede_transaction_amount'),
            array('header' => __('Products Subtotal', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'amounts.subtotal', 'meta_key' => 'lkn_rede_amounts_subtotal'),
            array('header' => __('Shipping Amount', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'amounts.shipping', 'meta_key' => 'lkn_rede_amounts_shipping'),
            array('header' => __('Interest/Discount', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'amounts.interest_discount', 'meta_key' => 'lkn_rede_amounts_interest_discount'),
            array('header' => __('Currency', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'amounts.currency', 'meta_key' => 'lkn_rede_amounts_currency'),
            
            // 6. SISTEMA (4 campos)
            array('header' => __('Environment', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'system.environment', 'meta_key' => 'lkn_rede_system_environment', 'format' => 'environment'),
            array('header' => 'Gateway', 'source' => 'toon', 'toon_path' => 'system.gateway', 'meta_key' => 'lkn_rede_system_gateway'),
            array('header' => __('Reference', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'system.reference', 'meta_key' => 'lkn_rede_system_reference'),
            array('header' => __('Request Date/Time', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'system.request_datetime', 'meta_key' => 'lkn_rede_system_request_datetime'),
            
            // 7. RESPOSTA (3 campos)
            array('header' => __('HTTP Status', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'response.http_status', 'meta_key' => 'lkn_rede_response_http_status'),
            array('header' => __('Return Code', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'response.return_code', 'meta_key' => '_wc_rede_transaction_return_code'),
            array('header' => __('Return Message', 'woo-rede'), 'source' => 'toon', 'toon_path' => 'response.return_message', 'meta_key' => '_wc_rede_transaction_return_message')
        );

        // ===== ADICIONAR COLUNAS DINÂMICAS DE PRODUTOS =====
        for ($i = 1; $i <= $max_products; $i++) {
            /* translators: %d: product index in the dynamic columns */
            $column_definitions[] = array('header' => sprintf(__('Product ID #%d', 'woo-rede'), $i), 'source' => 'product_field', 'field' => 'id', 'product_index' => $i - 1);
            /* translators: %d: product index in the dynamic columns */
            $column_definitions[] = array('header' => sprintf(__('Product Name #%d', 'woo-rede'), $i), 'source' => 'product_field', 'field' => 'name', 'product_index' => $i - 1);
            /* translators: %d: product index in the dynamic columns */
            $column_definitions[] = array('header' => sprintf(__('Product Price #%d', 'woo-rede'), $i), 'source' => 'product_field', 'field' => 'price', 'product_index' => $i - 1);
            /* translators: %d: product index in the dynamic columns */
            $column_definitions[] = array('header' => sprintf(__('Product Quantity #%d', 'woo-rede'), $i), 'source' => 'product_field', 'field' => 'quantity', 'product_index' => $i - 1);
            /* translators: %d: product index in the dynamic columns */
            $column_definitions[] = array('header' => sprintf(__('Product Attributes #%d', 'woo-rede'), $i), 'source' => 'product_field', 'field' => 'attributes', 'product_index' => $i - 1);
        }

        // Output headers
        $headers = array();
        foreach ($column_definitions as $col) {
            $headers[] = $col['header'];
        }
        
        $escaped_headers = array();
        foreach ($headers as $header) {
            $escaped_headers[] = $this->escape_csv_field($header);
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Data already escaped by escape_csv_field() method for XLS export
        echo implode($delimiter, $escaped_headers) . "\n";

        // ===== PROCESSAMENTO DOS PEDIDOS =====
        foreach ($order_ids as $order_id) {
            if (!$order_id) continue;

            $order = wc_get_order($order_id);
            if (!$order) continue;

            // Extrair dados TOON uma vez
            $transaction_data = $order->get_meta('lkn_rede_transaction_data');
            $data_format = $order->get_meta('lkn_rede_data_format');
            $parsed_data = array();
            
            if (!empty($transaction_data)) {
                $parsed_data = $this->parse_transaction_data($transaction_data, $data_format);
            }

            $row = array();

            // Processar cada coluna definida
            foreach ($column_definitions as $col) {
                $value = $this->extract_column_value($order, $parsed_data, $col);
                $row[] = $value;
            }

            // Output row
            $escaped_row = array();
            foreach ($row as $field) {
                $escaped_row[] = $this->escape_csv_field($field);
            }
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Data already escaped by escape_csv_field() method for XLS export
            echo implode($delimiter, $escaped_row) . "\n";
        }
    }

    /**
     * Get field value from parsed data or order meta
     */
    private function get_field_value($parsed_data, $field_path, $order, $meta_key)
    {
        // Try parsed data first
        if (!empty($parsed_data)) {
            $value = $this->get_nested_value($parsed_data, $field_path);
            if (!empty($value)) {
                return $value;
            }
        }
        
        // Fallback to order meta
        return $order->get_meta($meta_key);
    }

    /**
     * Extract column value based on definition
     */
    private function extract_column_value($order, $parsed_data, $column_def)
    {
        $value = '';

        // Extract raw value based on source
        switch ($column_def['source']) {
            case 'order':
                $value = $this->get_order_field($order, $column_def['field']);
                break;
                
            case 'meta':
                $value = $order->get_meta($column_def['meta_key']) ?: '';
                break;
                
            case 'toon':
                // Try TOON first, fallback to meta
                if (!empty($parsed_data) && !empty($column_def['toon_path'])) {
                    $value = $this->get_nested_value($parsed_data, $column_def['toon_path']);
                }
                if (empty($value) && !empty($column_def['meta_key'])) {
                    $value = $order->get_meta($column_def['meta_key']) ?: '';
                }
                break;
                
            case 'products':
                $items = $order->get_items();
                $value = $this->format_products_string($items);
                break;
                
            case 'product_field':
                $items = $order->get_items();
                $value = $this->get_product_field_value($items, $column_def['product_index'], $column_def['field']);
                break;
        }

        // Apply formatting if specified
        if (!empty($column_def['format'])) {
            $value = $this->apply_formatting($value, $column_def['format'], $order, $parsed_data);
        }

        // Always return string
        return strval($value ?: '');
    }

    /**
     * Get order field value
     */
    private function get_order_field($order, $field)
    {
        switch ($field) {
            case 'id':
                return $order->get_id();
                
            case 'date_created':
                return $order->get_date_created() ? $order->get_date_created()->date('Y-m-d H:i:s') : '';
                
            case 'status':
                return wc_get_order_status_name($order->get_status()) ?: '';
                
            case 'payment_method_title':
                return $order->get_payment_method_title() ?: '';
                
            case 'billing_name':
                return trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()) ?: '';
                
            case 'billing_email':
                return $order->get_billing_email() ?: '';
                
            case 'billing_phone':
                return $order->get_billing_phone() ?: '';
                
            case 'billing_document':
                $cpf = $order->get_meta('_billing_cpf');
                $cnpj = $order->get_meta('_billing_cnpj');
                return $cpf ?: ($cnpj ?: '');
                
            default:
                return '';
        }
    }

    /**
     * Apply formatting to value - TOON data já vem formatado, usar como está
     */
    private function apply_formatting($value, $format, $order = null, $parsed_data = array())
    {
        if (empty($value)) return '';

        switch ($format) {
            case 'person_type':
                // Só formatar se for código numérico
                return match ($value) {
                    '1' => __('Natural Person', 'woo-rede'),
                    '2' => __('Legal Entity', 'woo-rede'),
                    '0' => __('None', 'woo-rede'),
                    default => $value // Se já está formatado, usar como está
                };
                
            case 'gateway_type':
                // Se já está em português, usar como está
                if (in_array($value, [__('Credit', 'woo-rede'), __('Debit', 'woo-rede'), 'PIX'])) {
                    return $value;
                }
                // Só formatar valores em inglês  
                $value = strtolower(trim($value));
                return match ($value) {
                    'credit', 'creditcard' => __('Credit', 'woo-rede'),
                    'debit', 'debitcard' => __('Debit', 'woo-rede'), 
                    'pix' => 'PIX',
                    default => $value
                };
                
            case 'yes_no':
                // Se já está em português, usar como está
                if (in_array($value, [__('Yes', 'woo-rede'), __('No', 'woo-rede'), __('Success', 'woo-rede'), __('Failure', 'woo-rede')])) {
                    return $value;
                }
                // Só formatar valores em inglês ou booleanos
                if (is_bool($value)) {
                    return $value ? __('Yes', 'woo-rede') : __('No', 'woo-rede');
                }
                $value = strtolower(trim($value));
                return ($value === 'true' || $value === '1' || $value === 'yes' || $value === 'sim' || $value === 'sucesso') ? __('Yes', 'woo-rede') : __('No', 'woo-rede');
                
            case 'environment':
                // Se já está formatado, usar como está
                if (in_array($value, ['Sandbox', __('Production', 'woo-rede')])) {
                    return $value;
                }
                // Só formatar valores em inglês
                $value = strtolower(trim($value));
                return match ($value) {
                    'sandbox', 'test', 'testing' => 'Sandbox',
                    'production', 'prod', 'live' => __('Production', 'woo-rede'),
                    default => $value
                };
                
            default:
                return strval($value);
        }
    }

    /**
     * Get product attributes as formatted string - Enhanced to include custom form fields
     */
    private function get_product_attributes($product)
    {
        if (!$product) return '';
        
        $attributes = array();
        
        // Product attributes
        if ($product->get_attributes()) {
            foreach ($product->get_attributes() as $attribute_name => $attribute) {
                if (is_a($attribute, 'WC_Product_Attribute')) {
                    $attribute_label = wc_attribute_label($attribute_name);
                    
                    // Remove prefix "attribute_" if present
                    if (strpos(strtolower($attribute_label), 'attribute_') === 0) {
                        $attribute_label = substr($attribute_label, 10); // Remove "attribute_"
                    }
                    
                    $attribute_values = $attribute->get_options();
                    if (is_array($attribute_values)) {
                        $values = implode(', ', $attribute_values);
                        $attributes[] = $attribute_label . ': ' . $values;
                    }
                }
            }
        }
        
        // Variation attributes for variable products
        if ($product->is_type('variation')) {
            $variation_attributes = $product->get_variation_attributes();
            if (is_array($variation_attributes)) {
                foreach ($variation_attributes as $attr_name => $attr_value) {
                    $attr_label = wc_attribute_label($attr_name);
                    
                    // Remove prefix "attribute_" if present and clean up
                    if (strpos(strtolower($attr_label), 'attribute_') === 0) {
                        $attr_label = substr($attr_label, 10); // Remove "attribute_"
                    } elseif (strpos($attr_name, 'attribute_') === 0) {
                        $attr_label = substr($attr_name, 10); // Remove from original name
                        $attr_label = str_replace('pa_', '', $attr_label); // Remove taxonomy prefix
                        $attr_label = ucfirst($attr_label); // Capitalize first letter
                    }
                    
                    $attributes[] = $attr_label . ': ' . $attr_value;
                }
            }
        }
        
        // Always return string with proper formatting
        return implode(' - ', $attributes) ?: '';
    }

    /**
     * Get enhanced product attributes including ONLY order-specific data
     * Captures ONLY order item specific metadata (no standard product attributes)
     */
    private function get_enhanced_product_attributes($product, $order_item = null)
    {
        if (!$product) return '';
        
        // ONLY custom form fields from order item meta (campos específicos do pedido)
        if ($order_item) {
            return $this->extract_custom_form_fields($order_item);
        }
        
        return '';
    }

    /**
     * Extract all metadata from product and its variations
     * Captures ALL custom fields, ACF, meta boxes, plugin data, etc.
     * NO FILTERING - captures everything from product metadata
     */
    private function extract_product_metadata($product)
    {
        if (!$product) return '';
        
        $metadata = array();
        
        // Get ALL product metadata without any filtering
        $product_meta_data = $product->get_meta_data();
        foreach ($product_meta_data as $meta) {
            $meta_data = $meta->get_data();
            $meta_key = $meta_data['key'];  
            $meta_value = $meta_data['value'];
            
            // Only skip completely empty values
            if ($meta_value !== '' && $meta_value !== null) {
                $label = $this->format_product_meta_label($meta_key);
                $value = $this->format_meta_value($meta_value);
                $metadata[] = $label . ': ' . $value;
            }
        }
        
        // For variations, also get parent product metadata 
        if ($product->is_type('variation')) {
            $parent_product = wc_get_product($product->get_parent_id());
            if ($parent_product) {
                $parent_meta = $parent_product->get_meta_data();
                foreach ($parent_meta as $meta) {
                    $meta_data = $meta->get_data();
                    $meta_key = $meta_data['key'];
                    $meta_value = $meta_data['value'];
                    
                    // Only skip completely empty values
                    if ($meta_value !== '' && $meta_value !== null) {
                        $label = $this->format_product_meta_label($meta_key) . ' (Parent)';
                        $value = $this->format_meta_value($meta_value);
                        $metadata[] = $label . ': ' . $value;
                    }
                }
            }
        }
        
        // Get ACF fields if ACF is active
        if (function_exists('get_field_objects')) {
            $acf_fields = get_field_objects($product->get_id());
            if (is_array($acf_fields)) {
                foreach ($acf_fields as $field) {
                    if (!empty($field['value'])) {
                        $value = $this->format_meta_value($field['value']);
                        $metadata[] = 'ACF ' . $field['label'] . ': ' . $value;
                    }
                }
            }
        }
        
        return implode(' - ', $metadata);
    }
    /**
     * Format product meta key into readable label
     */
    private function format_product_meta_label($meta_key)
    {
        // Remove common prefixes
        $clean_key = $meta_key;
        $clean_key = ltrim($clean_key, '_');
        
        // Handle common patterns
        $replacements = array(
            'wc_' => '',
            'product_' => '',
            'custom_' => '',
            'meta_' => '',
            'field_' => '',
        );
        
        foreach ($replacements as $pattern => $replacement) {
            if (strpos($clean_key, $pattern) === 0) {
                $clean_key = substr($clean_key, strlen($pattern));
                break;
            }
        }
        
        // Convert to readable format
        $clean_key = str_replace('_', ' ', $clean_key);
        $clean_key = ucwords($clean_key);
        
        return $clean_key;
    }

    /**
     * Extract custom form fields from order item (student info, custom fields, etc.)
     * Captures ALL fields from order item meta without any filtering
     * NO PATTERNS OR FILTERING - captures everything from order item metadata
     */
    private function extract_custom_form_fields($order_item)
    {
        $custom_fields = array();
        
        // Get ALL order item meta data without any filtering
        $item_meta_data = $order_item->get_meta_data();
        
        foreach ($item_meta_data as $meta) {
            $meta_data = $meta->get_data();
            $meta_key = $meta_data['key'];
            $meta_value = $meta_data['value'];
            
            // Only skip completely empty values
            if ($meta_value !== '' && $meta_value !== null) {
                // Use key as label directly (cleaned up)
                $field_label = $this->generate_field_label($meta_key);
                
                // Format the value (handle arrays, objects, etc.)
                $formatted_value = $this->format_meta_value($meta_value);
                
                if (!empty($formatted_value)) {
                    $custom_fields[] = $field_label . ': ' . $formatted_value;
                }
            }
        }
        
        return implode("\n", $custom_fields);
    }
    
    /**
     * Generate human-readable field label from meta key (simplified - no patterns)
     */
    private function generate_field_label($meta_key)
    {
        // Simple cleanup: replace underscores with spaces and capitalize
        $label = str_replace('_', ' ', $meta_key);
        $label = ucwords($label);
        
        return $label;
    }
    
    /**
     * Format meta value for display (handle different data types)
     */
    private function format_meta_value($value)
    {
        // Handle null or empty
        if ($value === null || $value === '') {
            return '';
        }
        
        // Handle boolean
        if (is_bool($value)) {
            return $value ? __('Yes', 'woo-rede') : __('No', 'woo-rede');
        }
        
        // Handle arrays
        if (is_array($value)) {
            // If it's a simple indexed array, join with commas
            if (array_keys($value) === range(0, count($value) - 1)) {
                return implode(', ', array_filter($value));
            }
            
            // If it's associative array, format as key: value pairs
            $formatted = array();
            foreach ($value as $k => $v) {
                if (!empty($v)) {
                    $formatted[] = $k . ': ' . $this->format_meta_value($v);
                }
            }
            return implode('; ', $formatted);
        }
        
        // Handle objects
        if (is_object($value)) {
            // Try to convert to array first
            $array_value = json_decode(json_encode($value), true);
            if (is_array($array_value)) {
                return $this->format_meta_value($array_value);
            }
            return 'Object(' . get_class($value) . ')';
        }
        
        // Handle serialized data
        if (is_string($value) && @unserialize($value) !== false) {
            $unserialized = unserialize($value);
            return $this->format_meta_value($unserialized);
        }
        
        // Handle JSON strings
        if (is_string($value) && json_decode($value) !== null) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                return $this->format_meta_value($decoded);
            }
        }
        
        // Handle long strings (truncate if too long)
        if (is_string($value) && strlen($value) > 200) {
            return substr($value, 0, 200) . '...';
        }
        
        // Handle regular strings and numbers
        return strval($value);
    }

    /**
     * Get maximum number of products in any order from the given order IDs
     *
     * @since    1.0.0
     */
    private function get_max_products_in_orders($order_ids)
    {
        $max_products = 1; // Mínimo 1 produto
        
        foreach ($order_ids as $order_id) {
            if (!$order_id) continue;
            
            $order = wc_get_order($order_id);
            if (!$order) continue;
            
            $items = $order->get_items();
            $product_count = count($items);
            
            if ($product_count > $max_products) {
                $max_products = $product_count;
            }
        }
        
        return $max_products;
    }

    /**
     * Get specific field value for a product at given index
     *
     * @since    1.0.0
     */
    private function get_product_field_value($items, $product_index, $field)
    {
        if (empty($items)) {
            return '';
        }
        
        // Converter items para array indexado
        $items_array = array_values($items);
        
        // Verificar se o índice existe
        if (!isset($items_array[$product_index])) {
            return '';
        }
        
        $item = $items_array[$product_index];
        
        switch ($field) {
            case 'id':
                return strval($item->get_product_id() ?: '');
                
            case 'name':
                return strval($item->get_name() ?: '');
                
            case 'price':
                $total = $item->get_total() ?: 0;
                return 'R$ ' . number_format(floatval($total), 2, ',', '.');
                
            case 'quantity':
                return strval($item->get_quantity() ?: 0);
                
            case 'attributes':
                $product = $item->get_product();
                if ($product) {
                    // Use enhanced function to capture custom form fields + standard attributes
                    return $this->get_enhanced_product_attributes($product, $item);
                }
                return '';
                
            default:
                return '';
        }
    }



    /**
     * Escape field for CSV/XLS export
     *
     * @since    1.0.0
     */
    private function escape_csv_field($field)
    {
        // Convert to string and ensure UTF-8
        $field = (string) $field;
        $field = mb_convert_encoding($field, 'UTF-8', 'auto');
        
        // Escape double quotes by doubling them
        $field = str_replace('"', '""', $field);
        
        // If field contains delimiter, quotes, commas, or newlines, wrap in quotes
        if (strpos($field, "\t") !== false || strpos($field, '"') !== false || strpos($field, ",") !== false || strpos($field, "\n") !== false || strpos($field, "\r") !== false) {
            $field = '"' . $field . '"';
        }

        return $field;
    }

    /**
     * Parse transaction data based on format (TOON or JSON)
     * 
     * @param string $transaction_data Raw data
     * @param string $data_format Format indicator (toon or json)
     * @return array Parsed data structure
     * @since 1.0.0
     */
    private function parse_transaction_data($transaction_data, $data_format)
    {
        if (empty($transaction_data)) {
            return array();
        }

        // Se já é array, retorna direto
        if (is_array($transaction_data)) {
            return $transaction_data;
        }

        // Parse baseado no formato
        if ($data_format === 'toon') {
            return $this->parse_toon_data($transaction_data);
        } else {
            // Assume JSON como fallback
            $parsed = json_decode($transaction_data, true);
            return is_array($parsed) ? $parsed : array();
        }
    }

    /**
     * Parse TOON format data structure
     * 
     * @param string $toon_data TOON formatted string
     * @return array Parsed array structure  
     * @since 1.0.0
     */
    private function parse_toon_data($toon_data)
    {
        if (empty($toon_data) || !is_string($toon_data)) {
            return array();
        }

        $result = array();
        $lines = explode("\n", trim($toon_data));
        $current_section = null;

        foreach ($lines as $line) {
            $line = rtrim($line);
            if (empty($line)) continue;

            // Contar nível de indentação (espaços)
            $current_indent = strlen($line) - strlen(ltrim($line));
            $line = trim($line);

            // Se termina com ':', é uma seção
            if (substr($line, -1) === ':') {
                $section_name = rtrim($line, ':');
                
                if ($current_indent === 0) {
                    // Seção raiz
                    $current_section = $section_name;
                    $result[$current_section] = array();
                } elseif ($current_indent === 2 && $current_section) {
                    // Subseção não precisa criar estrutura aninhada no TOON
                    $current_section = $section_name;
                    if (!isset($result[$current_section])) {
                        $result[$current_section] = array();
                    }
                }
            } else {
                // É um valor chave: valor
                if (strpos($line, ': ') !== false) {
                    list($key, $value) = explode(': ', $line, 2);
                    $key = trim($key);  
                    $value = trim($value);
                    
                    // Remove aspas se existir tanto na chave quanto no valor
                    if ((substr($key, 0, 1) === '"' && substr($key, -1) === '"') ||
                        (substr($key, 0, 1) === "'" && substr($key, -1) === "'")) {
                        $clean_key = substr($key, 1, -1);
                    } else {
                        $clean_key = $key;
                    }
                    
                    if ((substr($value, 0, 1) === '"' && substr($value, -1) === '"') ||
                        (substr($value, 0, 1) === "'" && substr($value, -1) === "'")) {
                        $value = substr($value, 1, -1);
                    }

                    if ($current_section) {
                        // Armazenar tanto com a chave limpa quanto com a chave original
                        $result[$current_section][$clean_key] = $value;
                        
                        // Se a chave tem aspas, armazenar também com aspas para compatibilidade
                        if ($clean_key !== $key) {
                            $result[$current_section][$key] = $value;
                        }
                    }
                }
            }
        }

        return $result;
    }

    /**
     * Extract value from lkn_rede_transaction_data array with enhanced mapping
     *
     * @since    1.0.0
     */
    private function extract_from_transaction_data($meta_key, $transaction_data)
    {
        if (!is_array($transaction_data)) {
            return '';
        }

        // ===== MAPEAMENTO COMPLETO BASEADO NA ESTRUTURA TOON =====
        $mapping = array(
            // === GATEWAY SECTION ===
            'lkn_rede_gateway_masked' => array('gateway.masked', 'masked'),
            'lkn_rede_gateway_type' => array('gateway.type', 'type'),
            'lkn_rede_gateway_brand' => array('gateway.brand', 'brand'),
            'lkn_rede_gateway_expiry' => array('gateway.expiry', 'expiry'),
            '_wc_rede_transaction_holder' => array('gateway.holder_name', 'holder_name'),

            // === TRANSACTION SECTION ===
            'lkn_rede_transaction_tid' => array('transaction.tid', 'tid'),
            '_wc_rede_transaction_id' => array('transaction.tid', 'tid'), // TID é o mesmo que transaction ID
            '_wc_rede_transaction_nsu' => array('transaction.nsu', 'nsu'),
            '_wc_rede_transaction_authorization_code' => array('transaction.authorization_code', 'authorization_code'),
            'lkn_rede_transaction_capture' => array('transaction.capture', 'capture'),
            'lkn_rede_transaction_recurrent' => array('transaction.recurrent', 'recurrent'),
            'lkn_rede_transaction_3ds_auth' => array('transaction.3ds_auth', '3ds_auth', 'transaction."3ds_auth"'),
            '_wc_rede_installments' => array('transaction.installments', 'installments'),
            'lkn_rede_transaction_installment_amount' => array('transaction.installment_amount', 'installment_amount'),

            // === AMOUNTS SECTION (PRIORIDADE ABSOLUTA PARA TOON) ===
            '_wc_rede_transaction_amount' => array('amounts.total', 'total'),        // Total da transação do TOON
            'lkn_rede_amounts_subtotal' => array('amounts.subtotal', 'subtotal'),   // Subtotal do TOON
            'lkn_rede_amounts_shipping' => array('amounts.shipping', 'shipping'),   // Frete do TOON
            'lkn_rede_amounts_interest_discount' => array('amounts.interest_discount', 'interest_discount'),
            'lkn_rede_amounts_currency' => array('amounts.currency', 'currency'),

            // === SYSTEM SECTION ===
            'lkn_rede_system_environment' => array('system.environment', 'environment'),  // Ambiente do TOON
            'lkn_rede_system_gateway' => array('system.gateway', 'gateway'),
            'lkn_rede_system_reference' => array('system.reference', 'reference'),
            'lkn_rede_system_request_datetime' => array('system.request_datetime', 'request_datetime'),
            'lkn_rede_system_version_free' => array('system.version_free', 'version_free'),
            'lkn_rede_system_version_pro' => array('system.version_pro', 'version_pro'),

            // === CREDENTIALS SECTION ===
            'lkn_rede_credentials_pv_masked' => array('credentials.pv_masked', 'pv_masked'),
            'lkn_rede_credentials_token_masked' => array('credentials.token_masked', 'token_masked'),

            // === RESPONSE SECTION ===
            'lkn_rede_response_http_status' => array('response.http_status', 'http_status'),
            '_wc_rede_transaction_return_code' => array('response.return_code', 'return_code'),
            '_wc_rede_transaction_return_message' => array('response.return_message', 'return_message'),

            // === CAMPOS LEGACY/ANTIGOS ===
            '_wc_rede_transaction_last4' => array('gateway.last4', 'last4'),
            '_wc_rede_transaction_bin' => array('gateway.bin', 'bin'),
            '_wc_rede_pix_qr_code' => array('pix.qr_code', 'qr_code'),
            '_wc_rede_pix_txid' => array('pix.txid', 'txid'),
            '_wc_rede_pix_integration_time_expiration' => array('pix.expiration', 'expiration'),
            '_wc_rede_transaction_refund_id' => array('operations.refund_id', 'refund_id'),
            '_wc_rede_transaction_cancel_id' => array('operations.cancel_id', 'cancel_id')
        );

        if (!isset($mapping[$meta_key])) {
            return '';
        }

        $possible_paths = $mapping[$meta_key];
        
        // Tentar cada caminho possível
        foreach ($possible_paths as $path) {
            $value = $this->get_nested_value($transaction_data, $path);
            
            if (!empty($value) && $value !== null && $value !== '') {
                return (string) $value;
            }
        }

        return '';
    }

    /**
     * Get nested value from array using dot notation or direct key
     * 
     * @param array $data Source array
     * @param string $path Path like 'gateway.type' or just 'type'  
     * @return mixed Found value or empty string
     * @since 1.0.0
     */
    private function get_nested_value($data, $path)
    {
        if (!is_array($data)) {
            return '';
        }

        // Simplified debug for critical paths only
        $is_critical_debug = ($path === 'amounts.total' || $path === 'amounts.subtotal');

        // Se o caminho contém '.', é uma estrutura aninhada
        if (strpos($path, '.') !== false) {
            $keys = explode('.', $path);
            $value = $data;

            foreach ($keys as $key) {
                // Remover aspas se existir (ex: "3ds_auth" -> 3ds_auth)
                $clean_key = trim($key, '"\'');
                
                // Tentar primeiro com a chave limpa, depois com a chave original
                if (isset($value[$clean_key])) {
                    $value = $value[$clean_key];
                } elseif (isset($value[$key])) {
                    $value = $value[$key];
                } else {
                    return '';
                }
            }
            
            // Always return string
            return strval($value ?: '');
        } else {
            // Caminho simples, buscar diretamente
            $clean_path = trim($path, '"\'');
            
            // Tentar primeiro com a chave limpa, depois com a chave original
            if (isset($data[$clean_path])) {
                return strval($data[$clean_path] ?: '');
            } elseif (isset($data[$path])) {
                return strval($data[$path] ?: '');
            }
            
            return '';
        }
    }

    /**
     * Get consolidated product metadata in "key: value" format
     *
     * @since    1.0.0
     */
    private function get_consolidated_product_metadata($product, $product_name)
    {
        if (!$product) {
            return '';
        }

        // Metadados que devem ser excluídos
        $excluded_meta_keys = array(
            'lkn_wcip_subscription_limit',
            'lkn_wcip_subscription_interval_type',
            'lkn_wcip_subscription_interval_number',
            'lknRedeProdutctInterest'
        );

        $metadata_strings = array();
        
        // Para produtos variáveis, coletar metadados da variação E do produto pai
        if ($product->is_type('variation')) {
            // Primeiro coletar metadados da variação (mais específicos)
            $variation_meta = $product->get_meta_data();
            
            foreach ($variation_meta as $meta) {
                $meta_info = $meta->get_data();
                $meta_key = $meta_info['key'];
                $meta_value = $meta_info['value'];

                // Pular metadados internos e excluídos
                if (str_starts_with($meta_key, '_') || in_array($meta_key, $excluded_meta_keys)) {
                    continue;
                }

                // Pular se valor estiver vazio
                if (empty($meta_value)) {
                    continue;
                }

                // Formatar como "chave: valor"
                $metadata_strings[] = $meta_key . ': ' . $meta_value;
            }
            
            // Também buscar atributos de variação (cor, tamanho, etc.)
            $variation_attributes = $product->get_variation_attributes();
            foreach ($variation_attributes as $attribute_name => $attribute_value) {
                if (!empty($attribute_value)) {
                    // Remove o prefixo 'attribute_' se existir
                    $clean_attribute_name = str_replace('attribute_', '', $attribute_name);
                    // Remove prefixo pa_ se for taxonomia
                    $clean_attribute_name = str_replace('pa_', '', $clean_attribute_name);
                    
                    $metadata_strings[] = $clean_attribute_name . ': ' . $attribute_value;
                }
            }
            
            // Buscar metadados do produto pai (menos específicos)
            $parent_product = wc_get_product($product->get_parent_id());
            if ($parent_product) {
                $parent_meta = $parent_product->get_meta_data();
                foreach ($parent_meta as $meta) {
                    $meta_info = $meta->get_data();
                    $meta_key = $meta_info['key'];
                    $meta_value = $meta_info['value'];

                    // Pular metadados internos e excluídos  
                    if (str_starts_with($meta_key, '_') || in_array($meta_key, $excluded_meta_keys)) {
                        continue;
                    }

                    // Pular se valor estiver vazio
                    if (empty($meta_value)) {
                        continue;
                    }

                    // Verificar se já não foi adicionado pela variação
                    $parent_metadata = $meta_key . ': ' . $meta_value;
                    if (!in_array($parent_metadata, $metadata_strings)) {
                        $metadata_strings[] = $parent_metadata;
                    }
                }
            }
        } else {
            // Para produtos simples, usar a lógica original
            $meta_data = $product->get_meta_data();
            foreach ($meta_data as $meta) {
                $meta_info = $meta->get_data();
                $meta_key = $meta_info['key'];
                $meta_value = $meta_info['value'];

                // Pular metadados internos (começam com _) e excluídos
                if (str_starts_with($meta_key, '_') || in_array($meta_key, $excluded_meta_keys)) {
                    continue;
                }

                // Pular se valor estiver vazio 
                if (empty($meta_value)) {
                    continue;
                }

                // Formatar como "chave: valor"
                $metadata_strings[] = $meta_key . ': ' . $meta_value;
            }
        }

        return implode(' | ', $metadata_strings);
    }
}
