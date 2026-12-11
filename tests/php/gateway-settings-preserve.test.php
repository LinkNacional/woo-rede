<?php
/**
 * Teste puro (sem WordPress) da preservação de credenciais no save do gateway.
 *
 * Incidente 11/12: numa única transação `woocommerce_rede_credit_settings` e
 * `woocommerce_rede_debit_settings` foram gravados com pv/token/environment/
 * title/description vazios e enabled=no. O WooCommerce monta o array de save a
 * partir do POST: campo ausente vira string vazia. Quando a tabela do gateway
 * não é submetida (layout JS remontando o DOM, aba oculta, submit parcial), o
 * save persiste vazio e a loja perde a credencial.
 *
 * A regra: campo que NÃO veio no POST mantém o valor já salvo. Campo que veio
 * no POST com valor vazio é uma limpeza intencional do lojista e continua
 * valendo — é a diferença entre "não enviado" e "enviado vazio".
 *
 * Rodar:
 *   php tests/php/gateway-settings-preserve.test.php
 */

if (! defined('ABSPATH')) {
    define('ABSPATH', __DIR__);
}

require __DIR__ . '/../../vendor/autoload.php';

use Lknwoo\IntegrationRedeForWoocommerce\Includes\LknIntegrationRedeForWoocommerceHelper as Helper;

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
    echo '         esperado: ' . var_export($expected, true) . "\n";
    echo '         obtido:   ' . var_export($actual, true) . "\n";
}

$sensitive = array('pv', 'token', 'environment', 'title', 'description');

echo "\n=== POST sem a tabela do gateway: credenciais preservadas ===\n";
$stored = array(
    'enabled' => 'yes',
    'pv' => '10624432',
    'token' => '4f731ab777ef42dcbce211581c3c6304',
    'environment' => 'test',
    'title' => 'Pague com a Rede Crédito',
    'description' => 'Pague sua compra com cartão de crédito',
    'debug' => 'no',
);
$posted = array('enabled' => 'yes', 'debug' => 'no');

$out = Helper::mergePreservingStored($stored, $posted, $sensitive, array_keys($posted));

check('pv preservado', $out['pv'], '10624432');
check('token preservado', $out['token'], '4f731ab777ef42dcbce211581c3c6304');
check('environment preservado', $out['environment'], 'test');
check('title preservado', $out['title'], 'Pague com a Rede Crédito');
check('description preservada', $out['description'], 'Pague sua compra com cartão de crédito');

echo "\n=== campo enviado vazio é limpeza intencional ===\n";
$postedClear = array('enabled' => 'yes', 'pv' => '', 'token' => '', 'environment' => '', 'title' => '', 'description' => '');
$outClear = Helper::mergePreservingStored($stored, $postedClear, $sensitive, array_keys($postedClear));

check('pv limpo quando POST manda vazio', $outClear['pv'], '');
check('token limpo quando POST manda vazio', $outClear['token'], '');
check('environment limpo quando POST manda vazio', $outClear['environment'], '');

echo "\n=== campo enviado com valor novo vence ===\n";
$postedNew = array('enabled' => 'no', 'pv' => '99999999', 'token' => 'novo-token', 'environment' => 'production');
$outNew = Helper::mergePreservingStored($stored, $postedNew, $sensitive, array_keys($postedNew));

check('pv novo aplicado', $outNew['pv'], '99999999');
check('token novo aplicado', $outNew['token'], 'novo-token');
check('environment novo aplicado', $outNew['environment'], 'production');
check('title preservado porque nao veio', $outNew['title'], 'Pague com a Rede Crédito');

echo "\n=== nada inventado quando nao existe salvo nem enviado ===\n";
$outEmpty = Helper::mergePreservingStored(array('enabled' => 'yes'), array('enabled' => 'yes'), $sensitive, array('enabled'));

check('pv nao aparece do nada', array_key_exists('pv', $outEmpty), false);
check('enabled intacto', $outEmpty['enabled'], 'yes');

echo "\n----------------------------------------\n";
echo "Passou: $passed  |  Falhou: $failed\n";

exit($failed === 0 ? 0 : 1);
