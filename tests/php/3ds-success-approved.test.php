<?php
/**
 * Teste puro (sem WordPress) do validador do webhook 3DS de sucesso.
 *
 * Relato REDE-041 / WOOREDE-5.6.4-001: o fluxo de sucesso rejeitava apenas
 * `Declined` e nunca exigia `Approved`, então uma autorização `Pending`
 * (transação 3DS legítima do próprio atacante, ainda não aprovada) passava
 * na validação. Depois disso `process_3ds_order_status()` confiava no
 * `returnCode=00` do request e marcava o pedido como pago.
 *
 * O teste trava o comportamento do validador pelo lado observável:
 *   A. `success` + status `Pending` => rejeitado (o furo do relato);
 *   B. `success` + status `Approved` + amount correto => aceito;
 *   C. `success` + status `Declined` => rejeitado (regressão);
 *   D. `failure` + status `Approved` => rejeitado (regressão);
 *   E. `success` + `Approved` com amount diferente do cobrado => rejeitado;
 *   F. `success` sem TID => rejeitado (regressão do 5.5.3).
 *
 * Rodar:
 *   php tests/php/3ds-success-approved.test.php
 */

// ── Stubs mínimos no lugar do WordPress ─────────────────────────────────────
if (! defined('ABSPATH')) {
    define('ABSPATH', __DIR__);
}

$GLOBALS['OPTS'] = array();
$GLOBALS['API_BODY'] = '';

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
function get_transient($key)
{
    return false;
}
function wp_remote_get($url, $args = array())
{
    return array('code' => 200, 'body' => $GLOBALS['API_BODY']);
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
function sanitize_text_field($value)
{
    return is_string($value) ? trim($value) : '';
}
function wc_get_logger()
{
    return new class {
        public function error($msg, $ctx = array()) {}
        public function info($msg, $ctx = array()) {}
        public function warning($msg, $ctx = array()) {}
    };
}
function current_time($type, $gmt = 0)
{
    return time();
}
function wc_format_decimal($value, $decimals = 2)
{
    return number_format((float) $value, (int) $decimals, '.', '');
}

require __DIR__ . '/../../vendor/autoload.php';

$ENDPOINT = 'Lknwoo\\IntegrationRedeForWoocommerce\\Includes\\LknIntegrationRedeForWoocommerceWcEndpoint';

/**
 * Pedido falso com o mínimo que o validador consulta.
 */
class FakeOrder
{
    private $total;
    private $currency;
    private $meta;

    public function __construct($total = '100.00', $currency = 'BRL', array $meta = array())
    {
        $this->total = $total;
        $this->currency = $currency;
        $this->meta = $meta;
    }
    public function get_payment_method()
    {
        return 'rede_debit';
    }
    public function get_total()
    {
        return $this->total;
    }
    public function get_currency()
    {
        return $this->currency;
    }
    public function get_meta($key)
    {
        return $this->meta[$key] ?? '';
    }
}

/**
 * Prepara o estado do WordPress falso: settings do gateway + token em cache.
 */
function primeGateway($status, $amount = 10000, $tid = 'TID-123', $reference = '460-1796666296')
{
    $GLOBALS['OPTS']['woocommerce_rede_debit_settings'] = array(
        'environment' => 'test',
        'pv' => '1',
        'token' => '2',
    );

    $token = array('token' => 'fake-token', 'generated_at' => time());
    $GLOBALS['OPTS']['lkn_rede_oauth_token_rede_debit_test'] = base64_encode(json_encode($token));

    $GLOBALS['API_BODY'] = json_encode(array(
        'authorization' => array(
            'tid' => $tid,
            'reference' => $reference,
            'amount' => $amount,
            'status' => $status,
        ),
    ));
}

/**
 * Invoca o método privado verify_transaction_with_rede_api sem construtor.
 */
function callValidator($order, array $webhook_data, $validation_type)
{
    global $ENDPOINT;

    $ref = new ReflectionClass($ENDPOINT);
    $obj = $ref->newInstanceWithoutConstructor();
    $method = $ref->getMethod('verify_transaction_with_rede_api');
    $method->setAccessible(true);

    return $method->invoke($obj, $order, $webhook_data['tid'] ?? '', $webhook_data, $validation_type);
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

$order = new FakeOrder();
$webhook = array('tid' => 'TID-123', 'reference' => '460-1796666296', 'returnCode' => '00');

echo "\n=== success: só Approved passa ===\n";
primeGateway('Pending');
check('success + Pending => rejeitado', callValidator($order, $webhook, 'success'), false);

primeGateway('Approved');
check('success + Approved + amount correto => aceito', callValidator($order, $webhook, 'success'), true);

primeGateway('Declined');
check('success + Declined => rejeitado (regressão)', callValidator($order, $webhook, 'success'), false);

echo "\n=== failure: Approved continua rejeitado ===\n";
primeGateway('Approved');
check('failure + Approved => rejeitado (regressão)', callValidator($order, $webhook, 'failure'), false);

echo "\n=== amount cobrado precisa bater ===\n";
primeGateway('Approved', 9900);
check('success + Approved + amount menor => rejeitado', callValidator($order, $webhook, 'success'), false);

primeGateway('Approved', 10100);
check('success + Approved + amount maior => rejeitado', callValidator($order, $webhook, 'success'), false);

echo "\n=== o valor persistido no checkout vence o recálculo ===\n";
// Pedido cujo total atual é 100.00 (recálculo daria 10000), mas o valor
// efetivamente enviado à Rede no checkout foi 99.00 (9900). Isso acontece
// quando o lojista edita o pedido, muda as casas decimais ou a cotação BRL
// muda durante o desafio 3DS. O validador tem que usar o valor cobrado.
$orderCharged9900 = new FakeOrder('100.00', 'BRL', array('_wc_rede_charge_amount' => '9900'));

primeGateway('Approved', 9900);
check(
    'success usa o valor persistido (9900) e aceita',
    callValidator($orderCharged9900, $webhook, 'success'),
    true
);

primeGateway('Approved', 10000);
check(
    'success rejeita o total recalculado quando o cobrado foi 9900',
    callValidator($orderCharged9900, $webhook, 'success'),
    false
);

echo "\n=== TID obrigatório (regressão 5.5.3) ===\n";
primeGateway('Approved');
$noTid = array('tid' => '', 'reference' => '460-1796666296', 'returnCode' => '00');
check('success sem TID => rejeitado', callValidator($order, $noTid, 'success'), false);

echo "\n----------------------------------------\n";
echo "Passou: $passed  |  Falhou: $failed\n";

exit($failed === 0 ? 0 : 1);
