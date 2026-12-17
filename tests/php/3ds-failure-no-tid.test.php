<?php
/**
 * Teste puro (sem WordPress) do webhook 3DS de falha sem TID.
 *
 * Evidência pedido 517: o payload real da Rede em /wp-json/woorede/f/ chega
 * com `tid = " "` (returnCode=64, threeDSecure.returnCode=202). O validador
 * exigia TID não vazio e rejeitava o callback, deixando o pedido sem o meta
 * `_wc_rede_transaction_status = failed`.
 *
 * Comportamento travado:
 *   A. `failure` sem TID + reference persistida + assinatura válida => aceito;
 *   B. esse caminho NÃO chama a API da Rede com TID vazio;
 *   C. `failure` sem TID + reference diferente => rejeitado;
 *   D. `failure` sem TID + assinatura adulterada => rejeitado;
 *   E. `failure` sem TID + pedido legado sem metas => rejeitado;
 *   F. `success` sem TID continua rejeitado (não afrouxar);
 *   G. `failure` sem TID em pedido refunded/cancelled => rejeitado;
 *   H. `failure` com TID continua passando pela API (regressão).
 *
 * Rodar:
 *   php tests/php/3ds-failure-no-tid.test.php
 */

if (! defined('ABSPATH')) {
    define('ABSPATH', __DIR__);
}

$GLOBALS['OPTS'] = array();
$GLOBALS['API_BODY'] = '';
$GLOBALS['API_CALLS'] = 0;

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
    $GLOBALS['API_CALLS']++;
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
function wp_hash($data, $scheme = 'auth')
{
    return hash_hmac('sha256', $data . '|' . $scheme, 'test-site-salt');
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

class FakeOrder
{
    private $total;
    private $currency;
    private $meta;
    private $payment_method;
    private $paid;
    private $id;
    private $status;

    public function __construct($total = '100.00', $currency = 'BRL', array $meta = array(), $payment_method = 'rede_debit', $paid = false, $id = 517, $status = 'pending')
    {
        $this->total = $total;
        $this->currency = $currency;
        $this->meta = $meta;
        $this->payment_method = $payment_method;
        $this->paid = $paid;
        $this->id = $id;
        $this->status = $status;
    }
    public function get_payment_method()
    {
        return $this->payment_method;
    }
    public function get_total()
    {
        return $this->total;
    }
    public function get_currency()
    {
        return $this->currency;
    }
    public function get_id()
    {
        return $this->id;
    }
    public function is_paid()
    {
        return $this->paid;
    }
    public function get_status()
    {
        return $this->status;
    }
    public function get_meta($key)
    {
        return $this->meta[$key] ?? '';
    }
}

function expected_signature($order_id, $reference, $amount_cents)
{
    return wp_hash($order_id . '|' . $reference . '|' . (int) $amount_cents, 'lkn_rede_charge');
}

function primeGateway($status, $amount = 10000, $tid = 'TID-123', $reference = '517-1797531040')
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

function callValidator($order, array $webhook_data, $validation_type)
{
    global $ENDPOINT;

    $ref = new ReflectionClass($ENDPOINT);
    $obj = $ref->newInstanceWithoutConstructor();
    $method = $ref->getMethod('validate_webhook_security');
    $method->setAccessible(true);

    return $method->invoke($obj, $order, $webhook_data, $validation_type);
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

$REFERENCE = '517-1797531040';
$boundMeta = array(
    '_wc_rede_charge_amount' => '10000',
    '_wc_rede_expected_reference' => $REFERENCE,
    '_wc_rede_charge_signature' => expected_signature(517, $REFERENCE, 10000),
);
$orderBound = new FakeOrder('100.00', 'BRL', $boundMeta, 'rede_debit', false, 517, 'pending');
$failureNoTid = array(
    'reference' => $REFERENCE,
    'tid' => ' ',
    'returnCode' => '64',
    'returnMessage' => 'Transaction not processed. Try again.',
    'threeDSecure_returnCode' => '202',
);

echo "\n=== failure sem TID: valida por reference + assinatura ===\n";
primeGateway('Pending');

$GLOBALS['API_CALLS'] = 0;
check('failure sem TID + metas válidos => aceito', callValidator($orderBound, $failureNoTid, 'failure'), true);
check('failure sem TID não chama API com TID vazio', $GLOBALS['API_CALLS'], 0);

$forgedReference = '517-1797531999';
$webhookForgedRef = $failureNoTid;
$webhookForgedRef['reference'] = $forgedReference;
check('failure sem TID + reference diferente => rejeitado', callValidator($orderBound, $webhookForgedRef, 'failure'), false);

$tamperedMeta = $boundMeta;
$tamperedMeta['_wc_rede_charge_signature'] = expected_signature(517, $REFERENCE, 9900);
$orderTampered = new FakeOrder('100.00', 'BRL', $tamperedMeta, 'rede_debit', false, 517, 'pending');
check('failure sem TID + assinatura adulterada => rejeitado', callValidator($orderTampered, $failureNoTid, 'failure'), false);

$legacyOrder = new FakeOrder('100.00', 'BRL', array(), 'rede_debit', false, 517, 'pending');
check('failure sem TID + pedido legado sem metas => rejeitado', callValidator($legacyOrder, $failureNoTid, 'failure'), false);

$noSignatureMeta = $boundMeta;
unset($noSignatureMeta['_wc_rede_charge_signature']);
$orderNoSignature = new FakeOrder('100.00', 'BRL', $noSignatureMeta, 'rede_debit', false, 517, 'pending');
check('failure sem TID + sem assinatura => rejeitado', callValidator($orderNoSignature, $failureNoTid, 'failure'), false);

echo "\n=== success continua exigindo TID ===\n";
primeGateway('Approved', 10000, 'TID-123', $REFERENCE);
check('success sem TID => rejeitado', callValidator($orderBound, $failureNoTid, 'success'), false);

echo "\n=== status do pedido ===\n";
$orderRefunded = new FakeOrder('100.00', 'BRL', $boundMeta, 'rede_debit', false, 517, 'refunded');
check('failure sem TID + pedido estornado => rejeitado', callValidator($orderRefunded, $failureNoTid, 'failure'), false);

$orderCancelled = new FakeOrder('100.00', 'BRL', $boundMeta, 'rede_debit', false, 517, 'cancelled');
check('failure sem TID + pedido cancelado => rejeitado', callValidator($orderCancelled, $failureNoTid, 'failure'), false);

echo "\n=== failure com TID continua passando pela API ===\n";
primeGateway('Pending', 10000, 'TID-123', $REFERENCE);
$failureWithTid = $failureNoTid;
$failureWithTid['tid'] = 'TID-123';
$GLOBALS['API_CALLS'] = 0;
check('failure com TID + Pending => aceito', callValidator($orderBound, $failureWithTid, 'failure'), true);
check('failure com TID chama API', $GLOBALS['API_CALLS'], 1);

echo "\n----------------------------------------\n";
echo "Passou: $passed  |  Falhou: $failed\n";

exit($failed === 0 ? 0 : 1);
