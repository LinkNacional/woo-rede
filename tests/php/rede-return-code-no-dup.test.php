<?php
/**
 * Teste puro (sem WordPress) do metadado `lkn_rede_transaction_data`.
 *
 * Bug observado no pedido 519 (falha 3DS, returnCode 64): o bloco `response`
 * repetia a mesma frase em dois campos:
 *
 *   response:
 *     http_status: 400 - Requisição inválida
 *     return_code: 64 - Transação não processada. Tente novamente
 *     return_message: Transação não processada. Tente novamente
 *
 * `return_code` já trazia a mensagem traduzida, e `return_message` repetia a
 * mesma frase. Comportamento travado:
 *   A. `return_code` é só o código (ex.: "64"), sem a mensagem colada;
 *   B. `return_message` continua trazendo a mensagem traduzida (a parte clara
 *      do problema);
 *   C. sem returnCode, `return_code` vira "N/A" (regressão).
 *
 * Rodar:
 *   php tests/php/rede-return-code-no-dup.test.php
 */

if (! defined('ABSPATH')) {
    define('ABSPATH', __DIR__);
}

if (! function_exists('__')) {
    function __($text, $domain = null)
    {
        return $text;
    }
}
if (! function_exists('wc_get_price_decimals')) {
    function wc_get_price_decimals()
    {
        return 2;
    }
}
if (! function_exists('current_time')) {
    function current_time($type)
    {
        return '2026-12-17 15:36:19';
    }
}
if (! function_exists('wp_json_encode')) {
    function wp_json_encode($data)
    {
        return json_encode($data);
    }
}
if (! function_exists('sanitize_text_field')) {
    function sanitize_text_field($value)
    {
        return trim((string) $value);
    }
}
if (! function_exists('is_plugin_active')) {
    function is_plugin_active($plugin)
    {
        return true;
    }
}
if (! function_exists('get_option')) {
    function get_option($key, $default = false)
    {
        if ($key === 'lknRedeForWoocommerceProLicense') {
            return base64_encode('active');
        }
        return $default;
    }
}
if (! function_exists('get_woocommerce_currency')) {
    function get_woocommerce_currency()
    {
        return 'BRL';
    }
}

require __DIR__ . '/../../vendor/autoload.php';

$HELPER = 'Lknwoo\\IntegrationRedeForWoocommerce\\Includes\\LknIntegrationRedeForWoocommerceHelper';

class FakeOrder
{
    public $meta = array();

    public function get_subtotal()
    {
        return 59.9;
    }
    public function get_shipping_total()
    {
        return 15;
    }
    public function get_payment_method()
    {
        return 'rede_debit';
    }
    public function add_meta_data($key, $value, $unique = false)
    {
        $this->meta[$key] = $value;
    }
}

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

function run_metadata($returnCode, $returnMessage)
{
    global $HELPER;

    $order = new FakeOrder();
    $HELPER::saveTransactionMetadata(
        $order,
        array('3ds_auth' => 'failed', 'return_http' => '400'),
        '5448****0007',
        '05/28',
        'Teste',
        1,
        74.9,
        'BRL',
        'Mastercard',
        '106000000000',
        'token-secreto-123',
        '519-1797532563',
        519,
        'N/A',
        'Debit',
        'N/A',
        null,
        '',
        '',
        '',
        $returnCode,
        $returnMessage
    );

    $raw = $order->meta['lkn_rede_transaction_data'] ?? '';
    $decoded = $HELPER::decodeToonData($raw);

    return array($raw, $decoded);
}

echo "=== return_code sem repetir return_message ===\n";

// Usa a mensagem que a Rede devolveu no pedido 519 (já em pt_BR).
$raw = run_metadata('64', 'Transação não processada. Tente novamente');
$decoded = is_array($raw[1]) ? $raw[1] : array();
$response = $decoded['response'] ?? array();

check('return_code é apenas o código "64"', $response['return_code'] ?? null, '64');
check(
    'return_message mantém a mensagem do código (sem prefixo do código)',
    (bool) preg_match('/^64\s*-/', (string) ($response['return_message'] ?? '64')),
    false
);
check(
    'return_message não fica vazio',
    '' !== trim((string) ($response['return_message'] ?? '')),
    true
);

echo "\n=== sem returnCode ===\n";

$raw = run_metadata('', '');
$decoded = is_array($raw[1]) ? $raw[1] : array();
$response = $decoded['response'] ?? array();

check('return_code vira N/A', $response['return_code'] ?? null, 'N/A');

echo "\n----------------------------------------\n";
echo "Passou: $passed  |  Falhou: $failed\n";

exit($failed > 0 ? 1 : 0);
