<?php
/**
 * Teste puro (sem WordPress) do validador do webhook 3DS de sucesso.
 *
 * Relato REDE-041 / WOOREDE-5.6.4-001: o fluxo de sucesso aceitava uma
 * autorização `Pending` e não conferia o valor. Depois disso o pedido era
 * marcado como pago pelo `returnCode` da requisição.
 *
 * Este teste trava o comportamento do validador (validate_webhook_security)
 * pelo lado observável:
 *   A. `success` + status não aprovado => rejeitado;
 *   B. `success` + `Approved` + amount correto => aceito;
 *   C. `success` + `Declined` => rejeitado (regressão);
 *   D. `failure` + `Approved` => rejeitado (regressão);
 *   E. amount autorizado diferente do cobrado => rejeitado;
 *   F. o valor persistido no checkout vence o recálculo;
 *   G. TID ausente => rejeitado (regressão 5.5.3);
 *   H. reference diferente da persistida => rejeitado (hash_equals);
 *   I. assinatura de integridade adulterada => rejeitado;
 *   J. pedido já pago => rejeitado (replay);
 *   K. gateway que não é de cartão => rejeitado;
 *   L. pedido legado (sem os metas novos) => aceito (compatibilidade).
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

/**
 * Pedido falso com o mínimo que o validador consulta.
 */
class FakeOrder
{
    private $total;
    private $currency;
    private $meta;
    private $payment_method;
    private $paid;
    private $id;
    private $status;

    public function __construct($total = '100.00', $currency = 'BRL', array $meta = array(), $payment_method = 'rede_debit', $paid = false, $id = 460, $status = 'pending')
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

/**
 * Assinatura de integridade do par (reference, valor cobrado).
 * Duplica a fórmula do contrato para o teste não depender da implementação.
 */
function expected_signature($order_id, $reference, $amount_cents)
{
    return wp_hash($order_id . '|' . $reference . '|' . (int) $amount_cents, 'lkn_rede_charge');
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
 * Invoca validate_webhook_security (entrada real do handler) sem construtor.
 */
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

$REFERENCE = '460-1796666296';
$order = new FakeOrder();
$webhook = array('tid' => 'TID-123', 'reference' => $REFERENCE, 'returnCode' => '00');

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
// Total atual 100.00 (recálculo daria 10000), mas o cobrado foi 99.00.
$orderCharged9900 = new FakeOrder('100.00', 'BRL', array('_wc_rede_charge_amount' => '9900'));

primeGateway('Approved', 9900);
check('success usa o valor persistido (9900) e aceita', callValidator($orderCharged9900, $webhook, 'success'), true);

primeGateway('Approved', 10000);
check('success rejeita o total recalculado quando o cobrado foi 9900', callValidator($orderCharged9900, $webhook, 'success'), false);

echo "\n=== TID obrigatório (regressão 5.5.3) ===\n";
primeGateway('Approved');
$noTid = array('tid' => '', 'reference' => $REFERENCE, 'returnCode' => '00');
check('success sem TID => rejeitado', callValidator($order, $noTid, 'success'), false);

echo "\n=== reference persistida no checkout (hash_equals) ===\n";
$boundMeta = array(
    '_wc_rede_charge_amount' => '10000',
    '_wc_rede_expected_reference' => $REFERENCE,
    '_wc_rede_charge_signature' => expected_signature(460, $REFERENCE, 10000),
);
$orderBound = new FakeOrder('100.00', 'BRL', $boundMeta);

primeGateway('Approved', 10000);
check('reference igual à persistida => aceito', callValidator($orderBound, $webhook, 'success'), true);

$forgedReference = '460-1796666999';
primeGateway('Approved', 10000, 'TID-123', $forgedReference);
$webhookForgedRef = array('tid' => 'TID-123', 'reference' => $forgedReference, 'returnCode' => '00');
check(
    'reference diferente da persistida => rejeitado',
    callValidator($orderBound, $webhookForgedRef, 'success'),
    false
);

echo "\n=== assinatura de integridade ===\n";
// Atacante troca o valor persistido depois do charge. A assinatura foi gerada
// sobre 9900; agora o meta diz 10000 e a API devolve 10000. Sem assinatura,
// o binding de amount passaria.
$tamperedMeta = array(
    '_wc_rede_charge_amount' => '10000',
    '_wc_rede_expected_reference' => $REFERENCE,
    '_wc_rede_charge_signature' => expected_signature(460, $REFERENCE, 9900),
);
$orderTampered = new FakeOrder('100.00', 'BRL', $tamperedMeta);

primeGateway('Approved', 10000);
check(
    'assinatura adulterada => rejeitado',
    callValidator($orderTampered, $webhook, 'success'),
    false
);

echo "\n=== replay e gateway ===\n";
primeGateway('Approved', 10000);
$orderPaid = new FakeOrder('100.00', 'BRL', array('_wc_rede_transaction_status' => 'completed'), 'rede_debit', true);
check('pedido já pago => rejeitado (replay)', callValidator($orderPaid, $webhook, 'success'), false);

primeGateway('Approved', 10000);
$orderPix = new FakeOrder('100.00', 'BRL', array(), 'integration_rede_pix');
check('gateway PIX no /s => rejeitado', callValidator($orderPix, $webhook, 'success'), false);

echo "\n=== status do pedido: só pending ou failed ===\n";
primeGateway('Approved', 10000);
$orderRefunded = new FakeOrder('100.00', 'BRL', array('_wc_rede_charge_amount' => '10000'), 'rede_debit', false, 461, 'refunded');
check('success + pedido estornado => rejeitado', callValidator($orderRefunded, $webhook, 'success'), false);

primeGateway('Pending', 10000);
check('failure + pedido estornado => rejeitado', callValidator($orderRefunded, $webhook, 'failure'), false);

primeGateway('Approved', 10000);
$orderCancelled = new FakeOrder('100.00', 'BRL', array('_wc_rede_charge_amount' => '10000'), 'rede_debit', false, 462, 'cancelled');
check('success + pedido cancelado => rejeitado', callValidator($orderCancelled, $webhook, 'success'), false);

primeGateway('Pending', 10000);
check('failure + pedido cancelado => rejeitado', callValidator($orderCancelled, $webhook, 'failure'), false);

primeGateway('Approved', 10000);
$orderCompleted = new FakeOrder('100.00', 'BRL', array('_wc_rede_charge_amount' => '10000'), 'rede_debit', false, 463, 'completed');
check('success + pedido completed sem meta => rejeitado', callValidator($orderCompleted, $webhook, 'success'), false);

primeGateway('Pending', 10000);
check('failure + pedido completed => rejeitado', callValidator($orderCompleted, $webhook, 'failure'), false);

primeGateway('Approved', 10000);
$orderFailed = new FakeOrder('100.00', 'BRL', array(), 'rede_debit', false, 464, 'failed');
check('success + pedido failed => aceito', callValidator($orderFailed, $webhook, 'success'), true);

primeGateway('Pending', 10000);
$orderFailedF = new FakeOrder('100.00', 'BRL', array(), 'rede_debit', false, 464, 'failed');
check('failure + pedido failed => aceito', callValidator($orderFailedF, $webhook, 'failure'), true);

echo "\n=== compatibilidade com pedido legado ===\n";
// Pedido cobrado antes dos metas novos existirem: sem reference persistida e
// sem assinatura. O comportamento anterior tem que continuar valendo.
$orderLegacy = new FakeOrder('100.00', 'BRL', array());
primeGateway('Approved', 10000);
check('pedido legado (sem metas novos) => aceito', callValidator($orderLegacy, $webhook, 'success'), true);

echo "\n----------------------------------------\n";
echo "Passou: $passed  |  Falhou: $failed\n";

exit($failed === 0 ? 0 : 1);
