<?php
/**
 * Teste puro (sem WordPress) do limite de parcelas configurável.
 *
 * Contexto (issue #369): o campo "Max installments" era um select com opções
 * fixas — 1..12 no gateway de Crédito e 1..24 no de Débito/Crédito. O lojista
 * não conseguia configurar 21x (nem qualquer valor acima do respectivo teto),
 * embora o valor salvo já fosse respeitado por validate_fields()/getInstallments().
 *
 * A correção troca o select por um input numérico livre, limitado pelo próprio
 * input a 1..99. Este teste trava:
 *   1. os dois gateways expõem `max_parcels_number` como `type=number`;
 *   2. os limites do input são min=1 e max=99 (sem lista fixa de opções);
 *   3. getInstallments() para de gerar opções em 99 mesmo com valor salvo maior;
 *   4. getInstallments() gera as 99 opções quando o limite é 99;
 *   5. validate_installments() aceita 99x com o limite configurado em 99.
 *
 * Rodar:
 *   php tests/php/rede-max-installments.test.php
 */

// ── Stubs mínimos para carregar as classes sem o WordPress ──────────────────
if (! defined('ABSPATH')) {
    define('ABSPATH', __DIR__);
}

// Configuração controlável lida por get_option() em cada cenário.
$GLOBALS['lkn_options'] = array();
$GLOBALS['lkn_option_default'] = false;

if (! function_exists('__')) {
    function __($text, $domain = null)
    {
        return $text;
    }
}
if (! function_exists('esc_attr__')) {
    function esc_attr__($text, $domain = null)
    {
        return $text;
    }
}
if (! function_exists('esc_html__')) {
    function esc_html__($text, $domain = null)
    {
        return $text;
    }
}
if (! function_exists('esc_attr')) {
    function esc_attr($text)
    {
        return $text;
    }
}
if (! function_exists('esc_html')) {
    function esc_html($text)
    {
        return $text;
    }
}
if (! function_exists('esc_url')) {
    function esc_url($url)
    {
        return $url;
    }
}
if (! function_exists('wp_kses_post')) {
    function wp_kses_post($text)
    {
        return $text;
    }
}
if (! function_exists('wp_strip_all_tags')) {
    function wp_strip_all_tags($text)
    {
        return strip_tags($text);
    }
}
if (! function_exists('admin_url')) {
    function admin_url($path = '')
    {
        return 'http://example.test/wp-admin/' . $path;
    }
}
if (! function_exists('plugins_url')) {
    function plugins_url($path = '', $file = '')
    {
        return 'http://example.test/' . $path;
    }
}
if (! function_exists('plugin_dir_url')) {
    function plugin_dir_url($file = '')
    {
        return 'http://example.test/';
    }
}
if (! function_exists('sanitize_text_field')) {
    function sanitize_text_field($value)
    {
        return is_string($value) ? trim(strip_tags($value)) : $value;
    }
}
if (! function_exists('wp_unslash')) {
    function wp_unslash($value)
    {
        return is_string($value) ? stripslashes($value) : $value;
    }
}
if (! function_exists('absint')) {
    function absint($value)
    {
        return abs((int) $value);
    }
}
if (! function_exists('is_plugin_active')) {
    function is_plugin_active($plugin)
    {
        return false;
    }
}
if (! function_exists('apply_filters')) {
    function apply_filters($tag, $value)
    {
        return $value;
    }
}
if (! function_exists('wp_parse_args')) {
    function wp_parse_args($args, $defaults = array())
    {
        return array_merge($defaults, (array) $args);
    }
}
if (! function_exists('get_option')) {
    function get_option($key, $default = false)
    {
        if (array_key_exists($key, $GLOBALS['lkn_options'])) {
            return $GLOBALS['lkn_options'][$key];
        }
        return $default !== false ? $default : $GLOBALS['lkn_option_default'];
    }
}
if (! function_exists('update_option')) {
    function update_option($key, $value)
    {
        $GLOBALS['lkn_options'][$key] = $value;
        return true;
    }
}
if (! function_exists('delete_option')) {
    function delete_option($key)
    {
        unset($GLOBALS['lkn_options'][$key]);
        return true;
    }
}
if (! function_exists('wc_price')) {
    function wc_price($price)
    {
        return 'R$ ' . number_format((float) $price, 2, ',', '.');
    }
}
if (! function_exists('wp_json_encode')) {
    function wp_json_encode($value)
    {
        return json_encode($value);
    }
}
if (! class_exists('WC_Payment_Gateway')) {
    class WC_Payment_Gateway
    {
        public $id;
        public $form_fields = array();
        public $supports = array();
        public $settings = array();

        public function init_settings()
        {
            $this->settings = array();
        }

        public function get_option($key, $default = '')
        {
            return array_key_exists($key, $this->settings) ? $this->settings[$key] : $default;
        }
    }
}

require __DIR__ . '/../../vendor/autoload.php';

$CREDIT = 'Lknwoo\\IntegrationRedeForWoocommerce\\Includes\\LknIntegrationRedeForWoocommerceWcRedeCredit';
$DEBIT  = 'Lknwoo\\IntegrationRedeForWoocommerce\\Includes\\LknIntegrationRedeForWoocommerceWcRedeDebit';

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

/**
 * Instancia o gateway sem o construtor (que depende de WordPress/WooCommerce),
 * injeta o id e materializa o formulário de administração.
 */
function buildGateway($className, $gatewayId)
{
    $ref = new ReflectionClass($className);
    $obj = $ref->newInstanceWithoutConstructor();

    $idProp = $ref->getProperty('id');
    $idProp->setAccessible(true);
    $idProp->setValue($obj, $gatewayId);

    $obj->initFormFields();

    return $obj;
}

/**
 * Define um valor no mapa de opções lido pelos stubs.
 */
function setOption($key, $value)
{
    $GLOBALS['lkn_options'][$key] = $value;
}

/**
 * Lê o campo max_parcels_number renderizado.
 */
function maxParcelsField($gateway)
{
    return isset($gateway->form_fields['max_parcels_number'])
        ? $gateway->form_fields['max_parcels_number']
        : null;
}

/**
 * Invoca getInstallments() forçando o limite salvo via propriedade pública.
 */
function installmentsForLimit($className, $limit, $total = 1000)
{
    $ref = new ReflectionClass($className);
    $obj = $ref->newInstanceWithoutConstructor();

    $idProp = $ref->getProperty('id');
    $idProp->setAccessible(true);
    $idProp->setValue($obj, 'test');

    $limitProp = $ref->getProperty('max_parcels_number');
    $limitProp->setAccessible(true);
    $limitProp->setValue($obj, $limit);

    $minProp = $ref->getProperty('min_parcels_value');
    $minProp->setAccessible(true);
    $minProp->setValue($obj, 5);

    return $obj->getInstallments($total);
}

/**
 * Invoca validate_installments() com o limite vindo de get_option().
 */
function validateInstallments($className, $installments, $total, $maxParcels)
{
    setOption('max_parcels_number', $maxParcels);
    setOption('min_parcels_value', 5);

    $ref = new ReflectionClass($className);
    $obj = $ref->newInstanceWithoutConstructor();
    $idProp = $ref->getProperty('id');
    $idProp->setAccessible(true);
    $idProp->setValue($obj, 'test');
    $obj->settings = array(
        'max_parcels_number' => $maxParcels,
        'min_parcels_value' => 5,
    );

    $method = $ref->getMethod('validate_installments');
    $method->setAccessible(true);

    return $method->invoke($obj, array('rede_credit_installments' => $installments), $total);
}

$GLOBALS['lkn_options']['woocommerce_rede_credit_settings'] = array('max_parcels_number' => '12');
$GLOBALS['lkn_options']['woocommerce_rede_debit_settings'] = array('max_parcels_number' => '12');

$credit = buildGateway($CREDIT, 'rede_credit');
$debit  = buildGateway($DEBIT, 'rede_debit');

echo "\n=== Campo max_parcels_number é um input numérico livre ===\n";
$creditField = maxParcelsField($credit);
$debitField  = maxParcelsField($debit);

check('crédito expõe o campo', $creditField !== null, true);
check('débito expõe o campo', $debitField !== null, true);

check('crédito: type = number', $creditField['type'], 'number');
check('débito: type = number', $debitField['type'], 'number');

check('crédito: não usa lista fixa de opções', isset($creditField['options']), false);
check('débito: não usa lista fixa de opções', isset($debitField['options']), false);

check('crédito: min = 1', (string) $creditField['custom_attributes']['min'], '1');
check('crédito: max = 99', (string) $creditField['custom_attributes']['max'], '99');
check('débito: min = 1', (string) $debitField['custom_attributes']['min'], '1');
check('débito: max = 99', (string) $debitField['custom_attributes']['max'], '99');

// A descrição precisa alertar que o limite vem do PV e pode variar na Rede.
check(
    'crédito: descrição alerta sobre o limite do PV',
    stripos((string) $creditField['description'], 'PV') !== false && stripos((string) $creditField['description'], 'Rede') !== false,
    true
);
check(
    'débito: descrição alerta sobre o limite do PV',
    stripos((string) $debitField['description'], 'PV') !== false && stripos((string) $debitField['description'], 'Rede') !== false,
    true
);

echo "\n=== getInstallments() respeita e limita o teto em 99 ===\n";
$debit99 = installmentsForLimit($DEBIT, 99);
check('débito: 99x gera 99 opções', count($debit99), 99);
check('débito: última opção é 99x', end($debit99)['num'], 99);

$debitOver = installmentsForLimit($DEBIT, 500);
check('débito: limite 500 é travado em 99', count($debitOver), 99);
check('débito: última opção (limite 500) é 99x', end($debitOver)['num'], 99);

$credit99 = installmentsForLimit($CREDIT, 99);
check('crédito: 99x gera 99 opções', count($credit99), 99);
check('crédito: última opção é 99x', end($credit99)['num'], 99);

$creditOver = installmentsForLimit($CREDIT, 500);
check('crédito: limite 500 é travado em 99', count($creditOver), 99);

echo "\n=== validate_installments() aceita o limite configurado ===\n";
check('crédito aceita 99x com limite 99', validateInstallments($CREDIT, 99, 1000, 99), true);
check('crédito recusa 100x com limite 99', validateInstallments($CREDIT, 100, 1000, 99), false);
check('débito aceita 99x com limite 99', validateInstallments($DEBIT, 99, 1000, 99), true);
check('crédito aceita 21x com limite 21', validateInstallments($CREDIT, 21, 1000, 21), true);
check('crédito recusa 22x com limite 21', validateInstallments($CREDIT, 22, 1000, 21), false);

echo "\n----------------------------------------\n";
echo "Passou: $passed  |  Falhou: $failed\n";

exit($failed === 0 ? 0 : 1);
