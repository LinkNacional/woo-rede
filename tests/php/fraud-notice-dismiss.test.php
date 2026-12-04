<?php
/**
 * Teste puro (sem WordPress) do aviso de recomendação do plugin de antifraude
 * e da sua dispensa.
 *
 * Bug de origem: woo-rede e lkn-wc-gateway-cielo registravam a MESMA ação AJAX
 * (`wp_ajax_lkn_dismiss_fraud_notice`). O WordPress executa só o primeiro
 * handler registrado e encerra no wp_send_json_*; como o Cielo carrega antes
 * (ordem alfabética), clicar em dispensar no aviso da Rede gravava a option do
 * Cielo e o aviso da Rede voltava no próximo carregamento.
 *
 * Cobre: ação/nonce/option próprios (sem colisão), dispensa persistente,
 * checagem de capability e detecção do plugin de antifraude em TODOS os
 * formatos de pasta/arquivo (wp.org, repo e pasta customizada).
 *
 * Rodar:
 *   php tests/php/fraud-notice-dismiss.test.php
 */

// ── Stubs mínimos para carregar a classe sem o WordPress ───────────────────
if (! defined('ABSPATH')) {
    define('ABSPATH', __DIR__);
}
if (! defined('WP_PLUGIN_DIR')) {
    define('WP_PLUGIN_DIR', sys_get_temp_dir() . '/lkn-fraud-notice-plugins');
}
if (! defined('INTEGRATION_REDE_FOR_WOOCOMMERCE_DIR')) {
    define('INTEGRATION_REDE_FOR_WOOCOMMERCE_DIR', dirname(__DIR__, 2) . '/');
}
if (! defined('INTEGRATION_REDE_FOR_WOOCOMMERCE_DIR_URL')) {
    define('INTEGRATION_REDE_FOR_WOOCOMMERCE_DIR_URL', 'http://exemplo.local/wp-content/plugins/woo-rede/');
}
if (! defined('INTEGRATION_REDE_FOR_WOOCOMMERCE_VERSION')) {
    define('INTEGRATION_REDE_FOR_WOOCOMMERCE_VERSION', '5.6.4');
}

$GLOBALS['lkn_opts'] = array();
$GLOBALS['lkn_is_admin'] = true;
$GLOBALS['lkn_can'] = true;
$GLOBALS['lkn_nonce_ok'] = true;
$GLOBALS['lkn_queued'] = array();
$GLOBALS['lkn_json'] = null;
$GLOBALS['lkn_plugins'] = array();

/** Encerra a requisição como wp_send_json_* / check_ajax_referer fazem. */
final class LknFraudNoticeTestDie extends Exception {}

if (! function_exists('is_admin')) {
    function is_admin() { return $GLOBALS['lkn_is_admin']; }
    function wp_doing_ajax() { return false; }
    function current_user_can($capability) { return $GLOBALS['lkn_can']; }
    function get_option($key, $default = false) {
        return array_key_exists($key, $GLOBALS['lkn_opts']) ? $GLOBALS['lkn_opts'][$key] : $default;
    }
    function update_option($key, $value) { $GLOBALS['lkn_opts'][$key] = $value; return true; }
    function apply_filters($tag, $value) { return $value; }
    function wp_create_nonce($action) { return 'nonce-' . $action; }
    function check_ajax_referer($action, $field = 'nonce') {
        if (! $GLOBALS['lkn_nonce_ok']) {
            throw new LknFraudNoticeTestDie();
        }

        return true;
    }
    function admin_url($path = '') { return 'http://exemplo.local/wp-admin/' . $path; }
    function esc_attr($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
    function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
    function esc_url($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
    function esc_html_e($text, $domain = null) { echo esc_html($text); }
    function esc_attr_e($text, $domain = null) { echo esc_attr($text); }
    function __($text, $domain = null) { return $text; }
    function wp_kses($text, $allowed = array()) { return $text; }
    function esc_html__($text, $domain = null) { return htmlspecialchars((string) $text, ENT_QUOTES); }
    function wp_enqueue_style($handle = '', ...$rest) { $GLOBALS['lkn_queued'][] = 'style:' . $handle; }
    function wp_enqueue_script($handle = '', ...$rest) { $GLOBALS['lkn_queued'][] = 'script:' . $handle; }
    function get_plugins() { return $GLOBALS['lkn_plugins']; }
    function wp_send_json_success($data = null) {
        $GLOBALS['lkn_json'] = array('success' => true, 'data' => $data);
        throw new LknFraudNoticeTestDie();
    }
    function wp_send_json_error($data = null, $code = null) {
        $GLOBALS['lkn_json'] = array('success' => false, 'data' => $data, 'code' => $code);
        throw new LknFraudNoticeTestDie();
    }
}

$class = 'Lknwoo\\IntegrationRedeForWoocommerce\\Includes\\LknIntegrationRedeForWoocommerceFraudNotice';

require INTEGRATION_REDE_FOR_WOOCOMMERCE_DIR . 'Includes/LknIntegrationRedeForWoocommerceFraudNotice.php';

$passed = 0;
$failed = 0;

function check(string $label, bool $ok): void
{
    global $passed, $failed;

    if ($ok) {
        ++$passed;
        echo "OK    $label\n";
        return;
    }

    ++$failed;
    echo "FALHA $label\n";
}

/** Zera os guards estáticos ("um aviso por requisição" e cache de detecção). */
function resetGuards(string $class): void
{
    foreach (array('rendered', 'installed') as $name) {
        $property = new ReflectionProperty($class, $name);
        $property->setAccessible(true);
        $property->setValue(null, $name === 'installed' ? null : false);
    }
}

/** Cria o main file de um plugin instalado dentro do WP_PLUGIN_DIR de teste. */
function installPluginFile(string $relative): void
{
    $path = WP_PLUGIN_DIR . '/' . $relative;
    if (! is_dir(dirname($path))) {
        mkdir(dirname($path), 0777, true);
    }
    file_put_contents($path, "<?php\n");
}

function removePluginDir(): void
{
    if (! is_dir(WP_PLUGIN_DIR)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(WP_PLUGIN_DIR, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir(WP_PLUGIN_DIR);
}

function resetScenario(string $class): void
{
    removePluginDir();
    $GLOBALS['lkn_opts'] = array();
    $GLOBALS['lkn_is_admin'] = true;
    $GLOBALS['lkn_can'] = true;
    $GLOBALS['lkn_nonce_ok'] = true;
    $GLOBALS['lkn_queued'] = array();
    $GLOBALS['lkn_json'] = null;
    $GLOBALS['lkn_plugins'] = array();
    resetGuards($class);
}

function renderNotice(string $class): string
{
    $notice = new $class();
    ob_start();
    $notice->maybe_render_notice();

    return (string) ob_get_clean();
}

echo "=== Aviso dedicado (sem colisao de acao AJAX) ===\n";

check('classe dedicada do aviso existe', class_exists($class));

if (class_exists($class)) {
    resetScenario($class);

    check('acao AJAX e propria do Rede', 'lkn_rede_dismiss_fraud_notice' === constant($class . '::AJAX_DISMISS'));
    check('nao usa a acao compartilhada que o Cielo tambem registra', 'lkn_dismiss_fraud_notice' !== constant($class . '::AJAX_DISMISS'));
    check('nonce tem acao propria', 'lkn_rede_dismiss_fraud_notice_nonce' === constant($class . '::NONCE_DISMISS'));
    check('option principal de dispensa e a compartilhada', 'lkn_fraud_notice_dismissed' === constant($class . '::OPTION_DISMISSED'));
    check('lista de dispensa cobre as options historicas dos dois plugins',
        array('lkn_fraud_notice_dismissed', 'lkn_cielo_fraud_notice_dismissed', 'lkn_rede_fraud_notice_dismissed') === constant($class . '::OPTIONS_DISMISSED'));

    echo "\n=== Quando o aviso aparece ===\n";

    resetScenario($class);
    check('sem o plugin de antifraude => aparece', true === (new $class())->notice_would_show());

    resetScenario($class);
    installPluginFile('fraud-and-scam-detection-for-woocommerce/fraud-scam-detection-woocommerce.php');
    check('instalado pelo slug do wp.org => nao aparece', false === (new $class())->notice_would_show());

    resetScenario($class);
    installPluginFile('fraud-scam-detection-woocommerce/fraud-scam-detection-woocommerce.php');
    check('pasta do repo fraud-scam-detection-woocommerce => nao aparece', false === (new $class())->notice_would_show());

    resetScenario($class);
    installPluginFile('fraud-detection-for-woocommerce/fraud-detection-for-woocommerce.php');
    check('pasta do repo fraud-detection-for-woocommerce => nao aparece', false === (new $class())->notice_would_show());

    resetScenario($class);
    $GLOBALS['lkn_plugins'] = array(
        'antifraude-cliente/fraud-detection-for-woocommerce.php' => array('Name' => 'Fraud Detection for WooCommerce'),
    );
    check('pasta customizada detectada por get_plugins() => nao aparece', false === (new $class())->notice_would_show());

    resetScenario($class);
    $GLOBALS['lkn_plugins'] = array(
        'outro-plugin/outro.php' => array('Name' => 'Fraud Analytics for WooCommerce'),
    );
    check('plugin de nome parecido em pasta nao-fraud nao e confundido', true === (new $class())->notice_would_show());

    resetScenario($class);
    $GLOBALS['lkn_opts']['lkn_rede_fraud_notice_dismissed'] = 'yes';
    check('dispensado pela option nova => nao aparece', false === (new $class())->notice_would_show());

    resetScenario($class);
    $GLOBALS['lkn_opts']['lkn_fraud_notice_dismissed'] = 'yes';
    check('dispensado pela option historica do Rede => nao aparece', false === (new $class())->notice_would_show());

    resetScenario($class);
    $GLOBALS['lkn_opts']['lkn_cielo_fraud_notice_dismissed'] = 'yes';
    check('dispensado pela option historica do Cielo => nao aparece', false === (new $class())->notice_would_show());

    resetScenario($class);
    $GLOBALS['lkn_is_admin'] = false;
    check('fora do wp-admin => nao aparece', false === (new $class())->notice_would_show());

    resetScenario($class);
    $GLOBALS['lkn_can'] = false;
    check('sem manage_options => nao aparece', false === (new $class())->notice_would_show());

    echo "\n=== HTML e assets ===\n";

    resetScenario($class);
    $notice = new $class();
    $html = renderNotice($class);
    check('aviso traz data-action com a acao propria', false !== strpos($html, 'data-action="' . $class::AJAX_DISMISS . '"'));
    check('aviso traz nonce do proprio aviso', false !== strpos($html, 'data-nonce="nonce-' . $class::NONCE_DISMISS . '"'));
    check('aviso traz botao .notice-dismiss', false !== strpos($html, 'notice-dismiss'));
    check('aviso mantem o link de download do plugin gratuito', false !== strpos($html, 'wordpress.org/plugins/fraud-and-scam-detection-for-woocommerce'));
    check('duas chamadas na mesma requisicao => UM aviso', 1 === substr_count($html . renderNotice($class), 'data-action="' . $class::AJAX_DISMISS . '"'));

    resetScenario($class);
    $GLOBALS['lkn_queued'] = array();
    (new $class())->enqueue_assets();
    check('enfileira CSS e JS do aviso', 2 === count($GLOBALS['lkn_queued']));

    echo "\n=== Dispensa (AJAX) ===\n";

    resetScenario($class);
    $notice = new $class();
    $GLOBALS['lkn_json'] = null;
    try {
        $notice->dismiss_notice();
    } catch (LknFraudNoticeTestDie $die) {
    }
    check('dismiss responde success', true === ($GLOBALS['lkn_json']['success'] ?? null));
    check('dismiss grava a option do Rede', 'yes' === ($GLOBALS['lkn_opts']['lkn_fraud_notice_dismissed'] ?? null));
    check('dismiss grava tambem a option do Cielo (dispensa compartilhada)', 'yes' === ($GLOBALS['lkn_opts']['lkn_cielo_fraud_notice_dismissed'] ?? null));
    check('dismiss grava todas as options conhecidas', 0 === count(array_diff($class::OPTIONS_DISMISSED, array_keys(array_filter($GLOBALS['lkn_opts'], function ($v) { return 'yes' === $v; })))));

    resetScenario($class);
    $GLOBALS['lkn_opts']['lkn_cielo_fraud_notice_dismissed'] = 'yes';
    check('dispensa gravada pelo Cielo silencia o aviso do Rede', false === (new $class())->notice_would_show());

    resetScenario($class);
    $GLOBALS['lkn_can'] = false;
    $GLOBALS['lkn_json'] = null;
    try {
        (new $class())->dismiss_notice();
    } catch (LknFraudNoticeTestDie $die) {
    }
    check('dismiss sem manage_options => 403 e nada gravado', 403 === ($GLOBALS['lkn_json']['code'] ?? null) && ! isset($GLOBALS['lkn_opts']['lkn_fraud_notice_dismissed']));

    resetScenario($class);
    $GLOBALS['lkn_nonce_ok'] = false;
    $GLOBALS['lkn_json'] = null;
    try {
        (new $class())->dismiss_notice();
    } catch (LknFraudNoticeTestDie $die) {
    }
    check('dismiss com nonce invalido => nada gravado', ! isset($GLOBALS['lkn_opts']['lkn_fraud_notice_dismissed']) && null === $GLOBALS['lkn_json']);
}

echo "\n----------------------------------------\n";
echo "Passou: $passed  |  Falhou: $failed\n";

exit($failed === 0 ? 0 : 1);
