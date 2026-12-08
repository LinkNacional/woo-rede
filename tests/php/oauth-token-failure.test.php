<?php
/**
 * Teste puro (sem WordPress) do caminho de falha do token OAuth2 que gerava
 * DOIS registros no mesmo pedido (relato 18446).
 *
 * Cenário real: loja trocou sandbox -> produção. O cache tinha token velho.
 * A geração do token falhou com 401 invalid_client. O plugin:
 *   1. gravava um registro de "transação" na falha de OAuth (Sandbox/N/A fake);
 *   2. reutilizava o token expirado do cache e seguia para o POST do PIX;
 *   3. o POST tomava 4030 e gravava um SEGUNDO registro.
 *
 * Este teste trava quatro comportamentos pelo lado observável:
 *   A. falha de OAuth NÃO devolve token em cache (retorna null);
 *   B. falha de OAuth NÃO grava lkn_rede_transaction_data no pedido;
 *   C. trocar o ambiente (test<->production) invalida o cache de token;
 *   D. trocar PV/token continua invalidando (regressão do que já funcionava).
 *
 * Rodar:
 *   php tests/php/oauth-token-failure.test.php
 */

// ── Stubs mínimos no lugar do WordPress ─────────────────────────────────────
if (! defined('ABSPATH')) {
    define('ABSPATH', __DIR__);
}

$GLOBALS['OPTS'] = array();
$GLOBALS['HTTP_CODE'] = 401;
$GLOBALS['HTTP_BODY'] = '{"error":"invalid_client"}';
$GLOBALS['ORDER'] = null;

function get_option($key, $default = false)
{
    return array_key_exists($key, $GLOBALS['OPTS']) ? $GLOBALS['OPTS'][$key] : $default;
}
function update_option($key, $value)
{
    $GLOBALS['OPTS'][$key] = $value;
    return true;
}
function delete_option($key)
{
    unset($GLOBALS['OPTS'][$key]);
    return true;
}
function wp_remote_post($url, $args = array())
{
    return array('code' => $GLOBALS['HTTP_CODE'], 'body' => $GLOBALS['HTTP_BODY']);
}
function is_wp_error($thing)
{
    return false;
}
function wp_remote_retrieve_response_code($response)
{
    return isset($response['code']) ? $response['code'] : 0;
}
function wp_remote_retrieve_body($response)
{
    return isset($response['body']) ? $response['body'] : '';
}
function wp_json_encode($value)
{
    return json_encode($value);
}
function sanitize_text_field($value)
{
    return is_string($value) ? trim($value) : $value;
}
function wc_get_order($order_id)
{
    return $GLOBALS['ORDER'];
}
if (! function_exists('__')) {
    function __($text, $domain = null)
    {
        return $text;
    }
}
function wc_get_price_decimals()
{
    return 2;
}
function is_plugin_active($plugin)
{
    return false;
}
function get_plugins()
{
    return array();
}
function current_time($type = 'mysql')
{
    return gmdate('Y-m-d H:i:s');
}
function order_contains_subscription($order)
{
    return false;
}
function wc_price($value)
{
    return 'R$ ' . number_format((float) $value, 2, ',', '.');
}
function wp_strip_all_tags($text)
{
    return strip_tags($text);
}

if (! class_exists('WC_Payment_Gateway')) {
    class WC_Payment_Gateway
    {
        public $id = '';
        public $settings = array();

        public function get_option($key, $default = '')
        {
            return array_key_exists($key, $this->settings) ? $this->settings[$key] : $default;
        }

        public function process_admin_options()
        {
            return true;
        }
    }
}

/**
 * Pedido falso: registra meta gravada e responde qualquer outro método com null.
 */
class FakeOrder
{
    public $meta_keys = array();
    public $saved = 0;

    public function add_meta_data($key, $value, $unique = false)
    {
        $this->meta_keys[] = $key;
        return true;
    }
    public function save()
    {
        $this->saved++;
        return true;
    }
    public function get_id()
    {
        return 999;
    }
    public function get_currency()
    {
        return 'BRL';
    }
    public function get_total()
    {
        return 39.98;
    }
    public function get_billing_first_name()
    {
        return 'PEDRO';
    }
    public function get_billing_last_name()
    {
        return 'RENZO';
    }
    public function __call($name, $args)
    {
        return null;
    }
}

require __DIR__ . '/../../vendor/autoload.php';

$HELPER = 'Lknwoo\\IntegrationRedeForWoocommerce\\Includes\\LknIntegrationRedeForWoocommerceHelper';
$PIX    = 'Lknwoo\\IntegrationRedeForWoocommerce\\Includes\\LknIntegrationRedeForWoocommerceWcPixRede';

$passed = 0;
$failed = 0;

function check($description, $actual, $expected)
{
    global $passed, $failed;

    if ($actual === $expected) {
        $passed++;
        echo "  ok   - $description\n";
        return;
    }

    $failed++;
    echo "  FAIL - $description\n";
    echo "         esperado: " . var_export($expected, true) . "\n";
    echo "         obtido:   " . var_export($actual, true) . "\n";
}

function seed_gateway($gateway_id, $environment = 'test')
{
    $GLOBALS['OPTS']['woocommerce_' . $gateway_id . '_settings'] = array(
        'enabled' => 'yes',
        'pv' => '12345678',
        'token' => 'abcdef123456',
        'environment' => $environment,
    );
}

function seed_expired_cache($gateway_id, $environment = 'test')
{
    $GLOBALS['OPTS']['lkn_rede_oauth_token_' . $gateway_id . '_' . $environment] = base64_encode(json_encode(array(
        'token' => 'token-velho-do-cache',
        'expires_in' => 1439,
        'generated_at' => time() - 7200,
        'environment' => $environment,
        'gateway_id' => $gateway_id,
    )));
}

// ─────────────────────────────────────────────────────────────────────────────
echo "\n=== A. falha de OAuth nao reutiliza token expirado ===\n";

$GLOBALS['OPTS'] = array();
seed_gateway('rede_pix', 'production');
seed_expired_cache('rede_pix', 'production');

$token = call_user_func(array($HELPER, 'get_rede_oauth_token_for_gateway'), 'rede_pix', null);
check('401 invalid_client com cache expirado => null', $token, null);

$GLOBALS['OPTS'] = array();
seed_gateway('rede_credit', 'production');
$token = call_user_func(array($HELPER, 'get_rede_oauth_token_for_gateway'), 'rede_credit', null);
check('401 invalid_client sem nenhum cache => null', $token, null);

// ─────────────────────────────────────────────────────────────────────────────
echo "\n=== B. falha de OAuth nao grava registro de transacao no pedido ===\n";

$GLOBALS['OPTS'] = array();
seed_gateway('rede_pix', 'production');
seed_expired_cache('rede_pix', 'production');

$fake = new FakeOrder();
$GLOBALS['ORDER'] = $fake;

call_user_func(array($HELPER, 'get_rede_oauth_token_for_gateway'), 'rede_pix', 999);

$logged = array_values(array_filter($fake->meta_keys, function ($key) {
    return strpos($key, 'lkn_rede_transaction_data') !== false;
}));
check('falha de OAuth grava exatamente UM registro (nao dois)', count($logged), 1);

// ─────────────────────────────────────────────────────────────────────────────
echo "\n=== C. trocar ambiente invalida o cache de token ===\n";

$GLOBALS['OPTS'] = array();
$old_settings = array('enabled' => 'yes', 'pv' => '12345678', 'token' => 'abcdef123456', 'environment' => 'test');
$new_settings = array('enabled' => 'yes', 'pv' => '12345678', 'token' => 'abcdef123456', 'environment' => 'production');
$GLOBALS['OPTS']['woocommerce_rede_pix_settings'] = $old_settings;
$GLOBALS['OPTS']['lkn_rede_oauth_token_rede_pix_test'] = 'cache-test';
$GLOBALS['OPTS']['lkn_rede_oauth_token_rede_pix_production'] = 'cache-production';

$ref = new ReflectionClass($PIX);
$gw = $ref->newInstanceWithoutConstructor();
$gw->id = 'rede_pix';
$gw->settings = $new_settings;
$gw->process_admin_options();

check(
    'cache de test foi limpo ao mudar para production',
    isset($GLOBALS['OPTS']['lkn_rede_oauth_token_rede_pix_test']),
    false
);
check(
    'cache de production foi limpo ao mudar para production',
    isset($GLOBALS['OPTS']['lkn_rede_oauth_token_rede_pix_production']),
    false
);

// ─────────────────────────────────────────────────────────────────────────────
echo "\n=== D. trocar PV/token continua invalidando o cache ===\n";

$GLOBALS['OPTS'] = array();
$GLOBALS['OPTS']['woocommerce_rede_pix_settings'] = array('enabled' => 'yes', 'pv' => '12345678', 'token' => 'abcdef123456', 'environment' => 'test');
$GLOBALS['OPTS']['lkn_rede_oauth_token_rede_pix_test'] = 'cache-test';
$GLOBALS['OPTS']['lkn_rede_oauth_token_rede_pix_production'] = 'cache-production';

$gw = $ref->newInstanceWithoutConstructor();
$gw->id = 'rede_pix';
$gw->settings = array('enabled' => 'yes', 'pv' => '87654321', 'token' => 'abcdef123456', 'environment' => 'test');
$gw->process_admin_options();

check('cache limpo ao trocar o PV', isset($GLOBALS['OPTS']['lkn_rede_oauth_token_rede_pix_test']), false);

// ─────────────────────────────────────────────────────────────────────────────
echo "\n----------------------------------------\n";
echo "passed: $passed  failed: $failed\n";

exit($failed > 0 ? 1 : 0);
