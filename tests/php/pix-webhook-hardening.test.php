<?php
/**
 * Teste puro (sem WordPress) do endurecimento do webhook PIX no plugin FREE.
 *
 * Cobre o caminho `redePixListenerPro` (rota /redePRO/redePixListener, usada
 * quando o PRO não está ativo) e o `redePixListenerLegacy`:
 *   A. TID desconhecido => 200 (ack), não 404;
 *   B. repetição do mesmo TID usa cache negativo;
 *   C. buscas usam limit => 1;
 *   D. pedido rede_pix pending + transação Pending na API => 403, não marca pago;
 *   E. transação Approved na API => pedido pago;
 *   F. TID vazio continua 400.
 *
 * Rodar:
 *   php tests/php/pix-webhook-hardening.test.php
 */

if (! defined('ABSPATH')) {
    define('ABSPATH', __DIR__);
}

$GLOBALS['OPTS'] = array();
$GLOBALS['TRANSIENTS'] = array();
$GLOBALS['TRANSIENT_TTL'] = array();
$GLOBALS['QUERIES'] = array();
$GLOBALS['API_CODE'] = 200;
$GLOBALS['API_BODY'] = '';
$GLOBALS['API_CALLS'] = 0;
$GLOBALS['ORDER_BY_TID'] = array();

function get_option($key, $default = false)
{
    return array_key_exists($key, $GLOBALS['OPTS']) ? $GLOBALS['OPTS'][$key] : $default;
}
function update_option($key, $value)
{
    $GLOBALS['OPTS'][$key] = $value;
    return true;
}
function add_option($key, $value = '')
{
    if (! array_key_exists($key, $GLOBALS['OPTS'])) {
        $GLOBALS['OPTS'][$key] = $value;
    }
    return true;
}
function delete_option($key)
{
    unset($GLOBALS['OPTS'][$key]);
    return true;
}
function get_transient($key)
{
    return array_key_exists($key, $GLOBALS['TRANSIENTS']) ? $GLOBALS['TRANSIENTS'][$key] : false;
}
function set_transient($key, $value, $expiration = 0)
{
    $GLOBALS['TRANSIENTS'][$key] = $value;
    $GLOBALS['TRANSIENT_TTL'][$key] = $expiration;
    return true;
}
function delete_transient($key)
{
    unset($GLOBALS['TRANSIENTS'][$key]);
    return true;
}
function wc_get_order_statuses()
{
    return array('wc-pending' => 'Pending', 'wc-processing' => 'Processing');
}
function wc_get_orders($args = array())
{
    $GLOBALS['QUERIES'][] = $args;
    $tid = isset($args['meta_value']) ? $args['meta_value'] : '';
    if (isset($GLOBALS['ORDER_BY_TID'][$tid])) {
        return array($GLOBALS['ORDER_BY_TID'][$tid]);
    }
    return array();
}
function wc_get_logger()
{
    return new class {
        public function info($msg, $ctx = array()) {}
        public function error($msg, $ctx = array()) {}
        public function warning($msg, $ctx = array()) {}
    };
}
function current_time($type, $gmt = 0)
{
    return time();
}
function __($text, $domain = null)
{
    return $text;
}
function sanitize_text_field($value)
{
    return is_string($value) ? trim($value) : '';
}
function wp_clear_scheduled_hook($hook, $args = array())
{
    return 0;
}
function wp_remote_get($url, $args = array())
{
    $GLOBALS['API_CALLS']++;
    return array('code' => $GLOBALS['API_CODE'], 'body' => $GLOBALS['API_BODY']);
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

class WP_REST_Response
{
    public $data;
    public $status;
    public function __construct($data = null, $status = 200)
    {
        $this->data = $data;
        $this->status = $status;
    }
    public function get_status()
    {
        return $this->status;
    }
}

eval('namespace Lknwoo\IntegrationRedeForWoocommerce\Includes; final class LknIntegrationRedeForWoocommerceHelper {
    public static $token = "tok-qualquer";
    public static function isProLicenseValid() { return true; }
    public static function refresh_expired_rede_oauth_tokens($minutes = 20) {}
    public static function get_cached_rede_oauth_token_for_gateway($gatewayId, $environment) {
        return array("token" => self::$token);
    }
}');

require __DIR__ . '/../../vendor/autoload.php';

$ENDPOINT = 'Lknwoo\\IntegrationRedeForWoocommerce\\Includes\\LknIntegrationRedeForWoocommerceWcEndpoint';

class FakePixOrder
{
    public $id;
    public $status;
    public $payment_method;
    public $notes = array();
    public $paid_at = null;
    public function __construct($id, $status, $payment_method)
    {
        $this->id = $id;
        $this->status = $status;
        $this->payment_method = $payment_method;
    }
    public function get_id() { return $this->id; }
    public function get_status() { return $this->status; }
    public function get_payment_method() { return $this->payment_method; }
    public function set_date_paid($ts) { $this->paid_at = $ts; }
    public function update_status($status, $note = '') { $this->status = $status; }
    public function add_order_note($note) { $this->notes[] = $note; }
}

class FakePixRequest
{
    private $params;
    public function __construct(array $params) { $this->params = $params; }
    public function get_params() { return $this->params; }
    public function get_body() { return json_encode($this->params); }
}

$passed = 0;
$failed = 0;

function check(string $label, $actual, $expected): void
{
    global $passed, $failed;
    if ($actual === $expected) {
        $passed++;
        echo "  [ok]    {$label}\n";
        return;
    }
    $failed++;
    echo "  [FALHA] {$label}\n";
    echo '          esperado: ' . var_export($expected, true) . "\n";
    echo '          obtido:   ' . var_export($actual, true) . "\n";
}

function resetPix(): void
{
    $GLOBALS['TRANSIENTS'] = array();
    $GLOBALS['TRANSIENT_TTL'] = array();
    $GLOBALS['QUERIES'] = array();
    $GLOBALS['API_CODE'] = 200;
    $GLOBALS['API_BODY'] = '';
    $GLOBALS['API_CALLS'] = 0;
    $GLOBALS['ORDER_BY_TID'] = array();
    $GLOBALS['OPTS']['woocommerce_integration_rede_pix_settings'] = array(
        'environment' => 'production',
        'payment_complete_status' => 'processing',
    );
    $GLOBALS['OPTS']['woocommerce_rede_pix_settings'] = array(
        'environment' => 'production',
        'payment_complete_status' => 'processing',
    );
}

function endpoint(): object
{
    global $ENDPOINT;
    $ref = new ReflectionClass($ENDPOINT);
    return $ref->newInstanceWithoutConstructor();
}

$GLOBALS['ENDPOINT'] = endpoint();

echo "\n=== A/B/C. redePixListenerPro: TID desconhecido => 200 + cache + limit 1 ===\n";
resetPix();
$req = new FakePixRequest(array(
    'data' => array('id' => 'TID-DESCONHECIDO-1'),
    'events' => array('PV.UPDATE_TRANSACTION_PIX'),
));
$res = $GLOBALS['ENDPOINT']->redePixListenerPro($req);
check('TID desconhecido responde 200', $res->get_status(), 200);
check('fizeram 2 buscas no primeiro hit', count($GLOBALS['QUERIES']), 2);
check('primeira busca usa limit 1', $GLOBALS['QUERIES'][0]['limit'], 1);
check('segunda busca usa limit 1', $GLOBALS['QUERIES'][1]['limit'], 1);

$GLOBALS['QUERIES'] = array();
$res2 = $GLOBALS['ENDPOINT']->redePixListenerPro($req);
check('repetição do mesmo TID responde 200', $res2->get_status(), 200);
check('repetição usa cache negativo', count($GLOBALS['QUERIES']), 0);

echo "\n=== D. rede_pix pending + transação Pending na API => 403 ===\n";
resetPix();
$order = new FakePixOrder(900, 'pending', 'rede_pix');
$GLOBALS['ORDER_BY_TID']['TID-FORJADO-1'] = $order;
$GLOBALS['API_BODY'] = json_encode(array('authorization' => array('tid' => 'TID-FORJADO-1', 'status' => 'Pending')));
$req = new FakePixRequest(array(
    'data' => array('id' => 'TID-FORJADO-1'),
    'events' => array('PV.UPDATE_TRANSACTION_PIX'),
));
$res = $GLOBALS['ENDPOINT']->redePixListenerPro($req);
check('transação Pending na API responde 403', $res->get_status(), 403);
check('pedido continua pending', $order->get_status(), 'pending');
check('pedido não recebeu data paga', $order->paid_at, null);
check('nota de rejeição registrada', count($order->notes), 1);

echo "\n=== E. transação Approved na API => pedido pago ===\n";
resetPix();
$order2 = new FakePixOrder(901, 'pending', 'rede_pix');
$GLOBALS['ORDER_BY_TID']['TID-VALIDO-1'] = $order2;
$GLOBALS['API_BODY'] = json_encode(array('authorization' => array('tid' => 'TID-VALIDO-1', 'status' => 'Approved')));
$req = new FakePixRequest(array(
    'data' => array('id' => 'TID-VALIDO-1'),
    'events' => array('PV.UPDATE_TRANSACTION_PIX'),
));
$res = $GLOBALS['ENDPOINT']->redePixListenerPro($req);
check('transação Approved responde 200', $res->get_status(), 200);
check('pedido foi marcado processing', $order2->get_status(), 'processing');
check('pedido tem data paga', $order2->paid_at !== null, true);

echo "\n=== F. redePixListenerLegacy: desconhecido 200 e limit 1 ===\n";
resetPix();
$legacy = new FakePixRequest(array(
    'data' => array('id' => 'TID-LEGACY-DESCONHECIDO'),
    'events' => array('PV.UPDATE_TRANSACTION_PIX'),
));
$res = $GLOBALS['ENDPOINT']->redePixListenerLegacy($legacy);
check('legacy TID desconhecido responde 200', $res->get_status(), 200);
check('legacy busca usa limit 1', $GLOBALS['QUERIES'][0]['limit'], 1);

echo "\n=== G. TID vazio continua 400 ===\n";
resetPix();
$req = new FakePixRequest(array('events' => array('PV.UPDATE_TRANSACTION_PIX')));
$res = $GLOBALS['ENDPOINT']->redePixListenerPro($req);
check('sem TID responde 400', $res->get_status(), 400);


echo "\n=== H. pedido já pago (replay) não altera nada e não consulta API ===\n";
resetPix();
$orderPaid = new FakePixOrder(904, 'processing', 'rede_pix');
$GLOBALS['ORDER_BY_TID']['TID-REPLAY-1'] = $orderPaid;
$res = $GLOBALS['ENDPOINT']->redePixListenerPro(new FakePixRequest(array(
    'data' => array('id' => 'TID-REPLAY-1'),
    'events' => array('PV.UPDATE_TRANSACTION_PIX'),
)));
check('replay responde 200', $res->get_status(), 200);
check('pedido já pago segue processing', $orderPaid->get_status(), 'processing');
check('replay não consulta API', $GLOBALS['API_CALLS'], 0);
check('replay não grava nota', count($orderPaid->notes), 0);

echo "\n=== I. evento inválido não altera pedido nem consulta API ===\n";
resetPix();
$orderEvent = new FakePixOrder(905, 'pending', 'rede_pix');
$GLOBALS['ORDER_BY_TID']['TID-EVENT-1'] = $orderEvent;
$res = $GLOBALS['ENDPOINT']->redePixListenerPro(new FakePixRequest(array(
    'data' => array('id' => 'TID-EVENT-1'),
    'events' => array('PV.CANCEL_TRANSACTION_PIX'),
)));
check('evento inválido responde 200', $res->get_status(), 200);
check('evento inválido mantém pending', $orderEvent->get_status(), 'pending');
check('evento inválido não consulta API', $GLOBALS['API_CALLS'], 0);

echo "\n=== J. falha da API e TID divergente rejeitam o webhook ===\n";
resetPix();
$orderApiError = new FakePixOrder(906, 'pending', 'rede_pix');
$GLOBALS['ORDER_BY_TID']['TID-APIERR-1'] = $orderApiError;
$GLOBALS['API_CODE'] = 500;
$GLOBALS['API_BODY'] = 'erro';
$res = $GLOBALS['ENDPOINT']->redePixListenerPro(new FakePixRequest(array(
    'data' => array('id' => 'TID-APIERR-1'),
    'events' => array('PV.UPDATE_TRANSACTION_PIX'),
)));
check('API 500 responde 403', $res->get_status(), 403);
check('API 500 mantém pending', $orderApiError->get_status(), 'pending');

resetPix();
$orderMismatch = new FakePixOrder(907, 'pending', 'rede_pix');
$GLOBALS['ORDER_BY_TID']['TID-MISMATCH-1'] = $orderMismatch;
$GLOBALS['API_BODY'] = json_encode(array('authorization' => array('tid' => 'OUTRO-TID', 'status' => 'Approved')));
$res = $GLOBALS['ENDPOINT']->redePixListenerPro(new FakePixRequest(array(
    'data' => array('id' => 'TID-MISMATCH-1'),
    'events' => array('PV.UPDATE_TRANSACTION_PIX'),
)));
check('TID divergente na API responde 403', $res->get_status(), 403);
check('TID divergente mantém pending', $orderMismatch->get_status(), 'pending');

echo "\n=== K. cache negativo tem TTL de 6h e é por TID ===\n";
resetPix();
$GLOBALS['ENDPOINT']->redePixListenerPro(new FakePixRequest(array(
    'data' => array('id' => 'TID-CACHE-1'),
    'events' => array('PV.UPDATE_TRANSACTION_PIX'),
)));
$cacheKey = 'lkn_rede_pix_pro_unknown_tid_' . md5('TID-CACHE-1');
check('transient do TID desconhecido criado', isset($GLOBALS['TRANSIENTS'][$cacheKey]), true);
check('TTL do cache negativo é 21600s (6h)', $GLOBALS['TRANSIENT_TTL'][$cacheKey], 21600);
$GLOBALS['QUERIES'] = array();
$GLOBALS['ENDPOINT']->redePixListenerPro(new FakePixRequest(array(
    'data' => array('id' => 'TID-CACHE-2'),
    'events' => array('PV.UPDATE_TRANSACTION_PIX'),
)));
check('outro TID desconhecido não usa o cache anterior', count($GLOBALS['QUERIES']), 2);

echo "\n=== L. TID é sanitizado antes da busca ===\n";
resetPix();
$GLOBALS['ENDPOINT']->redePixListenerPro(new FakePixRequest(array(
    'data' => array('id' => '  TID-SANITIZE-1  '),
    'events' => array('PV.UPDATE_TRANSACTION_PIX'),
)));
check('PRO busca com TID sanitizado', $GLOBALS['QUERIES'][0]['meta_value'], 'TID-SANITIZE-1');
check('FREE busca com TID sanitizado', $GLOBALS['QUERIES'][1]['meta_value'], 'TID-SANITIZE-1');

resetPix();
$GLOBALS['ENDPOINT']->redePixListenerLegacy(new FakePixRequest(array(
    'data' => array('id' => '  TID-LEGACY-SAN  '),
    'events' => array('PV.UPDATE_TRANSACTION_PIX'),
)));
check('legacy busca com TID sanitizado', $GLOBALS['QUERIES'][0]['meta_value'], 'TID-LEGACY-SAN');

echo "\n=== M. gateway de outro método não é marcado pago ===\n";
resetPix();
$orderOther = new FakePixOrder(908, 'pending', 'bacs');
$GLOBALS['ORDER_BY_TID']['TID-OTHER-1'] = $orderOther;
$GLOBALS['API_BODY'] = json_encode(array('authorization' => array('tid' => 'TID-OTHER-1', 'status' => 'Approved')));
$res = $GLOBALS['ENDPOINT']->redePixListenerPro(new FakePixRequest(array(
    'data' => array('id' => 'TID-OTHER-1'),
    'events' => array('PV.UPDATE_TRANSACTION_PIX'),
)));
check('gateway bacs responde 200', $res->get_status(), 200);
check('gateway bacs segue pending', $orderOther->get_status(), 'pending');
check('gateway bacs não consulta API', $GLOBALS['API_CALLS'], 0);

echo "\n=== N. legacy valida transação na API e rejeita Pending ===\n";
resetPix();
$legacyPending = new FakePixOrder(909, 'pending', 'integration_rede_pix');
$GLOBALS['ORDER_BY_TID']['TID-LEG-PEND-1'] = $legacyPending;
$GLOBALS['API_BODY'] = json_encode(array('authorization' => array('tid' => 'TID-LEG-PEND-1', 'status' => 'Pending')));
$res = $GLOBALS['ENDPOINT']->redePixListenerLegacy(new FakePixRequest(array(
    'data' => array('id' => 'TID-LEG-PEND-1'),
    'events' => array('PV.UPDATE_TRANSACTION_PIX'),
)));
check('legacy transação Pending responde 403', $res->get_status(), 403);
check('legacy pedido segue pending', $legacyPending->get_status(), 'pending');

resetPix();
$legacyOk = new FakePixOrder(910, 'pending', 'integration_rede_pix');
$GLOBALS['ORDER_BY_TID']['TID-LEG-OK-1'] = $legacyOk;
$GLOBALS['API_BODY'] = json_encode(array('authorization' => array('tid' => 'TID-LEG-OK-1', 'status' => 'Approved')));
$res = $GLOBALS['ENDPOINT']->redePixListenerLegacy(new FakePixRequest(array(
    'data' => array('id' => 'TID-LEG-OK-1'),
    'events' => array('PV.UPDATE_TRANSACTION_PIX'),
)));
check('legacy transação Approved responde 200', $res->get_status(), 200);
check('legacy pedido vira processing', $legacyOk->get_status(), 'processing');

echo "\n=== O. pedido do gateway FREE (integration_rede_pix) pelo listener PRO valida ===\n";
resetPix();
$freePending = new FakePixOrder(911, 'pending', 'integration_rede_pix');
$GLOBALS['ORDER_BY_TID']['TID-FREE-PRO-1'] = $freePending;
$GLOBALS['API_BODY'] = json_encode(array('authorization' => array('tid' => 'TID-FREE-PRO-1', 'status' => 'Pending')));
$res = $GLOBALS['ENDPOINT']->redePixListenerPro(new FakePixRequest(array(
    'data' => array('id' => 'TID-FREE-PRO-1'),
    'events' => array('PV.UPDATE_TRANSACTION_PIX'),
)));
check('integration_rede_pix Pending pelo listener PRO responde 403', $res->get_status(), 403);
check('integration_rede_pix segue pending', $freePending->get_status(), 'pending');
check('nota de rejeição registrada', count($freePending->notes), 1);

echo "\n----------------------------------------\n";
echo "Passou: {$passed}  |  Falhou: {$failed}\n";

exit($failed === 0 ? 0 : 1);
