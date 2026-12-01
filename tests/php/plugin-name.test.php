<?php
/**
 * Teste puro (sem WordPress) do nome de exibição dos plugins.
 *
 * Contexto: o e.Rede migrou para o Itaú Checkout. O plugin passa a se chamar
 * "Rede Itaú Checkout for WooCommerce — Payment PIX, Credit Card and Debit"
 * (PRO: "... PRO"). O slug e o text domain continuam os mesmos (woo-rede /
 * rede-for-woocommerce-pro), então nada de tradução ou update quebra.
 *
 * Este teste trava:
 *   1. o header do plugin gratuito traz o nome novo e mantém o text domain;
 *   2. o header do PRO traz o nome novo com o sufixo PRO;
 *   3. o README.txt do wp.org abre com o nome novo e mantém as tags;
 *   4. não sobrou o nome antigo em arquivos de código/README do gratuito;
 *   5. não sobrou o nome antigo em arquivos de código/README do PRO.
 *
 * Rodar:
 *   php tests/php/plugin-name.test.php
 */

if (! defined('INTEGRATION_REDE_FOR_WOOCOMMERCE_DIR')) {
    define('INTEGRATION_REDE_FOR_WOOCOMMERCE_DIR', dirname(__DIR__, 2) . '/');
}

$freeDir = rtrim(INTEGRATION_REDE_FOR_WOOCOMMERCE_DIR, '/');
$proDir = dirname($freeDir) . '/rede-for-woocommerce-pro';

$freeName = 'Rede Itaú Checkout for WooCommerce — Payment PIX, Credit Card and Debit';
$proName = 'Rede Itaú Checkout for WooCommerce PRO';
$oldName = 'Integration Rede Itaú for WooCommerce';
$oldShortName = 'Rede Itaú for WooCommerce';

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

/** Nome do plugin no header, extraído do comentário @wordpress-plugin. */
function headerPluginName(string $file): string
{
    if (! file_exists($file)) {
        return '';
    }

    $source = (string) file_get_contents($file);
    if (false === preg_match('/^\s*\*\s*Plugin Name:\s*(.+)$/m', $source, $m)) {
        return '';
    }

    return trim($m[1]);
}

/** Text domain do header, para provar que não mudou. */
function headerTextDomain(string $file): string
{
    if (! file_exists($file)) {
        return '';
    }

    $source = (string) file_get_contents($file);
    if (false === preg_match('/^\s*\*\s*Text Domain:\s*(.+)$/m', $source, $m)) {
        return '';
    }

    return trim($m[1]);
}

/** Junta o conteúdo dos arquivos PHP/MD/TXT do plugin, sem vendor e sem tests. */
function pluginSourceText(string $dir): string
{
    $buffer = '';
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        /** @var SplFileInfo $file */
        $path = $file->getPathname();
        $relative = ltrim(str_replace($dir, '', $path), '/');

        if (preg_match('#^(vendor|tests|node_modules|\.git)/#', $relative)) {
            continue;
        }
        if (! preg_match('/\.(php|md|txt)$/', $relative)) {
            continue;
        }
        $buffer .= "\n" . (string) file_get_contents($path);
    }

    return $buffer;
}

echo "=== Header do plugin gratuito ===\n";

$freeHeader = $freeDir . '/integration-rede-for-woocommerce.php';
check('header do free traz o nome novo', $freeName === headerPluginName($freeHeader));
check('header do free mantém o text domain woo-rede', 'woo-rede' === headerTextDomain($freeHeader));

echo "\n=== Header do plugin PRO ===\n";

// O PRO é outro repositório e só existe ao lado no ambiente local.
// No CI do gratuito ele não é clonado, então as checagens são puladas.
$proHeader = $proDir . '/rede-for-woocommerce-pro.php';
if (is_dir($proDir)) {
    check('header do PRO traz o nome novo com sufixo PRO', $proName === headerPluginName($proHeader));
    check(
        'header do PRO mantém o Requires Plugins woo-rede',
        file_exists($proHeader) && false !== strpos((string) file_get_contents($proHeader), 'Requires Plugins:  woocommerce, woo-rede')
    );
} else {
    echo "PULADO repo PRO ausente em $proDir (checagens do PRO rodam no repo dele)\n";
}

echo "\n=== README do wp.org ===\n";

$readme = (string) file_get_contents($freeDir . '/README.txt');
check('título do README.txt traz o nome novo', false !== strpos($readme, "=== $freeName ==="));
check('README.txt mantém as tags atuais', false !== strpos($readme, 'Tags: rede, pix, cartao credito, itau, pagamento'));

echo "\n=== Nome antigo não sobrou no gratuito ===\n";

$freeSource = pluginSourceText($freeDir);
check('free sem "' . $oldName . '"', false === strpos($freeSource, $oldName));
check('free sem "' . $oldShortName . '"', false === strpos($freeSource, $oldShortName));

echo "\n=== Nome antigo não sobrou no PRO ===\n";

if (is_dir($proDir)) {
    $proSource = pluginSourceText($proDir);
    check('PRO sem "' . $oldName . '"', false === strpos($proSource, $oldName));
    check('PRO sem "' . $oldShortName . '"', false === strpos($proSource, $oldShortName));
} else {
    echo "AVISO repo PRO não encontrado em $proDir\n";
}

echo "\n----------------------------------------\n";
echo "Passou: $passed  |  Falhou: $failed\n";

exit($failed === 0 ? 0 : 1);
