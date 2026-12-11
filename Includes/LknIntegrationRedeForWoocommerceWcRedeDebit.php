<?php

namespace Lknwoo\IntegrationRedeForWoocommerce\Includes;

if ( ! defined( 'ABSPATH' ) ) exit;

use Exception;
use Lknwoo\IntegrationRedeForWoocommerce\Includes\LknIntegrationRedeForWoocommerceWcRedeAbstract;
use WC_Order;
use WP_Error;

final class LknIntegrationRedeForWoocommerceWcRedeDebit extends LknIntegrationRedeForWoocommerceWcRedeAbstract
{
    /**
     * Enable 3DS authentication
     * @var bool
     */
    public $enable_3ds;

    /**
     * 3DS fallback behavior
     * @var string
     */
    public $threeds_fallback_behavior;

    public function __construct()
    {
        $this->id = 'rede_debit';
        $this->has_fields = true;
        $this->method_title = esc_attr__('Pay with Rede Debit and Credit 3DS', 'woo-rede');
        $this->method_description = esc_attr__('Enables and configures payments with Rede Debit and Credit cards using 3D Secure', 'woo-rede');
        $this->supports = array(
            'products',
            'refunds',
        );

        $this->icon = LknIntegrationRedeForWoocommerceHelper::getUrlIcon();

        $this->initFormFields();

        $this->init_settings();

        $this->title = $this->get_option('title');
        $this->description = $this->get_option('description');

        $this->environment = $this->get_option('environment');
        $this->pv = $this->get_option('pv');
        $this->token = $this->get_option('token');

        if ($this->get_option('enabled_soft_descriptor') === 'yes') {
            $this->soft_descriptor = preg_replace('/\W/', '', $this->get_option('soft_descriptor'));
        } elseif ($this->get_option('enabled_soft_descriptor') === 'no') {
            if (get_option('lknIntegrationRedeForWoocommerceSoftDescriptorErrorDebit')) {
                update_option('lknIntegrationRedeForWoocommerceSoftDescriptorErrorDebit', false);
            }
        }

        // Auto capture configurável igual ao rede_credit
        $this->auto_capture = sanitize_text_field($this->get_option('auto_capture')) == 'no' ? false : true;
        $this->max_parcels_number = $this->get_option('max_parcels_number');
        $this->min_parcels_value = $this->get_option('min_parcels_value');

        $this->partner_module = $this->get_option('module');
        $this->partner_gateway = $this->get_option('gateway');

        $this->enable_3ds = true; // 3DS sempre ativo para débito
        $this->threeds_fallback_behavior = $this->get_option('3ds_fallback_behavior', 'decline');

        $this->debug = $this->get_option('debug');

        $this->log = $this->get_logger();

        $this->configs = $this->getConfigsRedeDebit();
        
        // Hook para processar retorno do 3DS nas URLs simplificadas
        add_action('init', array($this, 'handle_3ds_return'));

        if (!has_action('init', array($this, 'show_3ds_error_message'))) {
            add_action('init', array($this, 'show_3ds_error_message'));
        }
    }

    /**
     * Valida a validade do cartão do débito por mês/ano, sem strtotime.
     *
     * O formatter do checkout sempre envia MM/AA; aqui o ano de 2 dígitos é
     * expandido para 4 antes da comparação, evitando que "05/30" seja lido como
     * 30 de maio do ano corrente (bug do fluxo legado baseado em strtotime).
     * Sobrepor este método mantém o fluxo de crédito inalterado.
     *
     * @param string $expiry
     * @throws Exception
     */
    protected function validate_expiration_date($expiry)
    {
        switch (LknIntegrationRedeForWoocommerceHelper::evaluateCardExpiration($expiry)) {
            case LknIntegrationRedeForWoocommerceHelper::EXPIRY_INVALID:
                throw new Exception(esc_attr__('Expiration date must contain 2 or 4 digits', 'woo-rede'));
            case LknIntegrationRedeForWoocommerceHelper::EXPIRY_EXPIRED:
                throw new Exception(esc_attr__('Card expiration date must be future.', 'woo-rede'));
        }
    }

    /**
     * Fields validation.
     *
     * @return bool
     */
    public function validate_fields()
    {
        if (empty($_POST['rede_debit_number'])) {
            wc_add_notice(esc_attr__('Card number is a required field', 'woo-rede'), 'error');

            return false;
        }

        if (empty($_POST['rede_debit_expiry'])) {
            wc_add_notice(esc_attr__('Card expiration is a required field', 'woo-rede'), 'error');

            return false;
        }

        if (empty($_POST['rede_debit_cvc'])) {
            wc_add_notice(esc_attr__('Card security code is a required field', 'woo-rede'), 'error');

            return false;
        }

        if (! ctype_digit(sanitize_text_field(wp_unslash($_POST['rede_debit_cvc'])))) {
            wc_add_notice(esc_attr__('Card security code must be a numeric value', 'woo-rede'), 'error');
            return false;
        }

        if (strlen(sanitize_text_field(wp_unslash($_POST['rede_debit_cvc']))) < 3) {
            wc_add_notice(esc_attr__('Card security code must be at least 3 digits long', 'woo-rede'), 'error');
            return false;
        }

        // Recurso PRO: com o campo do titular desabilitado não exige o nome aqui
        // (o nome é obtido do pedido em process_payment).
        if (! $this->isCardholderNameDisabled() && empty($_POST['rede_debit_holder_name'])) {
            wc_add_notice(esc_attr__('Cardholder name is a required field', 'woo-rede'), 'error');

            return false;
        }

        return true;
    }

    /**
     * Obtém token de autenticação OAuth2 usando sistema de cache específico do gateway
     */
    /**
     * Consulta o status real da transação na API da Rede
     * Útil para verificar se um 3DS pendente foi abandonado ou concluído
     * 
     * @param string $tid TID da transação
     * @return string|null 'Approved', 'Declined', 'Pending', ou null em caso de erro/transação não encontrada
     */
    private function query_rede_transaction_status($tid)
    {
        try {
            $access_token = $this->get_oauth_token(null);
            
            if ($this->environment === 'production') {
                $apiUrl = 'https://api.userede.com.br/erede/v2/transactions/' . $tid;
            } else {
                $apiUrl = 'https://sandbox-erede.useredecloud.com.br/v2/transactions/' . $tid;
            }
            
            $response = wp_remote_get($apiUrl, array(
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer ' . $access_token
                ),
                'timeout' => 15
            ));
            
            if (is_wp_error($response)) {
                return null;
            }
            
            $response_code = wp_remote_retrieve_response_code($response);
            $response_body = wp_remote_retrieve_body($response);
            
            
            if ($response_code === 404) {
                // Transação não encontrada — provavelmente nunca foi concluída
                return null;
            }
            
            if ($response_code !== 200) {
                return null;
            }
            
            $transaction_data = json_decode($response_body, true);
            $authorization = $transaction_data['authorization'] ?? array();
            
            if (empty($authorization)) {
                return null;
            }
            
            $status = $authorization['status'] ?? '';
            
            if (in_array($status, array('Approved', 'Declined', 'Pending'))) {
                return $status;
            }
            
            return null;
            
        } catch (Exception $e) {
            return null;
        }
    }

    /**
     * Consulta o status da transação na API da Rede por reference
     * ATENÇÃO: Este método foi removido porque a API da Rede NÃO aceita
     * reference no path de GET /v2/transactions/{id} — apenas TID.
     * O método query_rede_transaction_status() deve ser usado com o TID.
     */

    private function get_oauth_token($order_id = null)
    {
        $token = LknIntegrationRedeForWoocommerceHelper::get_rede_oauth_token_for_gateway($this->id, $order_id);
        
        if ($token === null) {
            throw new Exception(__('Could not obtain the OAuth2 authentication token for ', 'woo-rede') . esc_html($this->id));
        }
        
        return $token;
    }

    /**
     * Processa status do pedido
     */
    private function process_order_status_v2($order, $transaction_response, $note = '')
    {
        $return_code = $transaction_response['returnCode'] ?? '';
        $return_message = $transaction_response['returnMessage'] ?? '';
        
        // Determinar se foi capturado baseado na resposta da transação
        $capture = $transaction_response['capture'] ?? true; // Default true pois debit sempre captura
        
        // Para transações credit processadas via debit gateway, verificar auto_capture
        $card_kind = $transaction_response['kind'] ?? 'debit';
        if ($card_kind === 'credit') {
            $capture = $transaction_response['capture'] ?? $this->auto_capture;
        }
        
        /* translators: %s: return message from payment processor */
        $status_note = sprintf('Rede[%s]', LknIntegrationRedeForWoocommerceAbecsCodes::resolveForGateway($this->id, $return_code, $return_message));
        $order->add_order_note('[' . $this->id . '] ' . $status_note . ' ' . $note);

        if ($return_code == '00') {
            if ($capture) {
                // Status configurável pelo usuário para pagamentos aprovados com captura
                $payment_complete_status = $this->get_option('payment_complete_status', 'processing');
                $order->set_date_paid(current_time('timestamp', true));
                $order->update_status($payment_complete_status);
                apply_filters("integration_rede_for_woocommerce_change_order_status", $order, $this);
            } else {
                // Para pagamentos credit sem captura, aguardando captura manual
                $order->update_status('on-hold');
                wc_reduce_stock_levels($order->get_id());
            }
        } else {
            $order->update_status('failed', $status_note);
        }

        // Esvazia o carrinho apenas se disponível (contexto de checkout regular)
        if (function_exists('WC') && WC() && WC()->cart) {
            WC()->cart->empty_cart();
        }
    }

    /**
     * Processa transação de débito/crédito
     */
    private function process_debit_and_credit_transaction_v2($reference, $order_total, $cardData, $order_id, $order = null, $order_currency = 'BRL', $creditExpiry = '', $skip_3ds = false)
    {
        $access_token = $this->get_oauth_token($order_id);
        
        $amount = str_replace(".", "", number_format($order_total, 2, '.', ''));

        // SEGURANÇA: persiste o valor EXATO enviado à Rede. O webhook 3DS
        // precisa comparar contra este valor, não contra um recálculo feito
        // no retorno — entre o checkout e o retorno o lojista pode editar o
        // pedido, mudar as casas decimais da loja ou a cotação BRL pode
        // mudar, e aí um pagamento legítimo seria rejeitado.
        if ($order) {
            $order->update_meta_data('_wc_rede_charge_amount', (int) $amount);
            $order->update_meta_data('_wc_rede_expected_reference', (string) $reference);
            $order->update_meta_data(
                '_wc_rede_charge_signature',
                LknIntegrationRedeForWoocommerceHelper::sign_charge_payload($order->get_id(), (string) $reference, (int) $amount)
            );
            $order->save();
        }
        
        if ($this->environment === 'production') {
            $apiUrl = 'https://api.userede.com.br/erede/v2/transactions';
        } else {
            $apiUrl = 'https://sandbox-erede.useredecloud.com.br/v2/transactions';
        }

        // Determinar o kind e capture baseado no tipo de cartão
        $card_type = isset($cardData['card_type']) ? $cardData['card_type'] : 'debit';
        $installments = isset($cardData['installments']) ? $cardData['installments'] : 1;
        
        // Auto capture condicional: sempre true para debit, configurável para credit
        $capture = ($card_type === 'debit') ? true : $this->auto_capture;

        $body = array(
            'capture' => $capture,
            'kind' => $card_type, // Dinâmico: 'debit' ou 'credit'
            'reference' => (string)$reference,
            'amount' => (int)$amount,
            'cardholderName' => $cardData['card_holder'],
            'cardNumber' => $cardData['card_number'],
            'expirationMonth' => (int)$cardData['card_expiration_month'],
            'expirationYear' => (int)$cardData['card_expiration_year'],
            'securityCode' => $cardData['card_cvv'],
            'subscription' => false,
            'origin' => 1,
            'distributorAffiliation' => 0
        );
        
        // Adiciona parcelas apenas para crédito
        if ($card_type === 'credit' && $installments >= 1) {
            $body['installments'] = $installments;
        }
        
        // Add 3D Secure configuration if enabled (para débito e crédito)
        if ($this->enable_3ds && ! $skip_3ds) {
            
            // onFailure SEMPRE 'decline': cancelamento/timeout no desafio 3DS recusam a transação.
            // A opção "Continuar sem 3DS" (3ds_fallback_behavior) afeta SOMENTE o caso
            // "cartão não registrado no 3DS" (returnCode 204), tratado com reenvio sem 3DS abaixo.
            
            $body['threeDSecure'] = array(
                'embedded' => true, // Integração direta na página (true) ou redirecionamento (false)
                'onFailure' => 'decline', // Recusa se o cliente cancelar ou o desafio falhar/timeout
                'device' => array(
                    'colorDepth' => 24, // Profundidade de cores do monitor. Aceita: 1, 4, 8, 15, 16, 24, 32, 48
                    'deviceType3ds' => 'BROWSER', // Tipo de dispositivo. Aceita: 'BROWSER', 'SDK'
                    'javaEnabled' => false, // Java habilitado no navegador. Aceita: true, false
                    'language' => 'pt-BR', // Idioma do navegador. Formato ISO 639-1: 'pt-BR', 'en-US', etc.
                    'screenHeight' => 500, // Altura da tela em pixels. Aceita: número inteiro
                    'screenWidth' => 500, // Largura da tela em pixels. Aceita: número inteiro
                    'timeZoneOffset' => 3 // Fuso horário em horas.
                ),
            );
            
            // URLs simplificadas - não precisamos dos parâmetros pois os dados vêm no webhook
            $success_return_url = home_url('/wp-json/woorede/s/');
            $failed_return_url = home_url('/wp-json/woorede/f/');

            $body['urls'] = array(
                array(
                    'kind' => 'threeDSecureSuccess', // URL de retorno em caso de autenticação bem-sucedida
                    'url' => $success_return_url
                ),
                array(
                    'kind' => 'threeDSecureFailure', // URL de retorno em caso de falha na autenticação
                    'url' => $failed_return_url
                )
            );
        }
        
        if ($this->get_option('enabled_soft_descriptor') === 'yes' && !empty($this->soft_descriptor)) {
            $body['softDescriptor'] = $this->soft_descriptor;
        }

        // Debug: Log complete payload being sent to API (SECURITY: mask sensitive data)
        $safe_body = $body;
        if (isset($safe_body['cardNumber'])) {
            $safe_body['cardNumber'] = '**** **** **** ' . substr($body['cardNumber'], -4);
        }
        if (isset($safe_body['securityCode'])) {
            $safe_body['securityCode'] = '***';
        }

        $response = wp_remote_post($apiUrl, array(
            'method' => 'POST',
            'headers' => array(
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $access_token,
                'Transaction-Response' => 'brand-return-opened'
            ),
            'body' => wp_json_encode($body),
            'timeout' => 60
        ));

        if (is_wp_error($response)) {
            // Marca transação como falha para permitir retry (erro de rede não chegou na Rede)
            if ($order) {
                $order->update_meta_data('_wc_rede_transaction_status', 'failed');
                $order->delete_meta_data('_wc_rede_pending_3ds_time');
                $order->save();
            }
            
            // Salvar metadados em caso de erro da requisição
            $error_message = __('Request error: ', 'woo-rede') . $response->get_error_message();
            $translated_error_message = $this->translateRedeErrorMessage(44, $error_message);
            
            if ($order) {
                $customErrorResponse = LknIntegrationRedeForWoocommerceHelper::createCustomErrorResponse(
                    500,
                    44,
                    $translated_error_message
                );
                LknIntegrationRedeForWoocommerceHelper::saveTransactionMetadata(
                    $order, $customErrorResponse, $cardData['card_number'], $creditExpiry, $cardData['card_holder'],
                    $installments, $order_total, $order_currency, '', $this->pv, $this->token,
                    $reference, $order_id, $capture, $card_type, $cardData['card_cvv'],
                    $this, '', '', '', 44, $translated_error_message
                );
                $order->save();
            }
            throw new Exception(esc_html($translated_error_message));
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        $response_data = json_decode($response_body, true);
        
        // Adicionar o status HTTP no response_data
        if (is_array($response_data)) {
            $response_data['return_http'] = $response_code;
        } else {
            $response_data = array('return_http' => $response_code);
        }

        // ===== Fallback "Continuar sem 3DS" para cartões NÃO registrados no 3DS (returnCode 204) =====
        // Diferente de cancelamento/timeout (recusados via onFailure=decline), o cartão não registrado
        // no 3DS pode seguir como transação comum se o lojista habilitou "Continuar sem 3DS".
        if (($response_data['returnCode'] ?? '') === '204' && $this->threeds_fallback_behavior === 'continue' && ! $skip_3ds) {
            if ($order) {
                $order->add_order_note('[' . $this->id . '] ' . __('Card not enrolled in 3D Secure. Retrying transaction without 3DS (fallback "continue without 3DS").', 'woo-rede'));
            }
            // Reenvia a transação SEM o bloco threeDSecure para autorizar como transação comum
            return $this->process_debit_and_credit_transaction_v2(
                $reference,
                $order_total,
                $cardData,
                $order_id,
                $order,
                $order_currency,
                $creditExpiry,
                true
            );
        }

        if ($response_code !== 200 && $response_code !== 201) {
            $abecs_enabled = LknIntegrationRedeForWoocommerceAbecsCodes::isAbecsEnabled($this->id);
            $error_message = $abecs_enabled ? __('Transaction error', 'woo-rede') : __('Transaction error', 'woo-rede');
            $return_code = $response_data['returnCode'] ?? 500;

            if (isset($response_data['returnMessage'])) {
                $error_message = $response_data['returnMessage'];
            } elseif (isset($response_data['errors']) && is_array($response_data['errors'])) {
                $error_message = implode(', ', $response_data['errors']);
            } elseif (isset($response_data['returnCode']) && $response_data['returnCode'] === '204') {
                // Cardholder not registered for 3DS - sempre decline independente do tipo de cartão
                
                if ($card_type === 'debit') {
                    // Para débito, 3DS é sempre obrigatório - sempre decline
                    $error_message = __('3D Secure authentication is mandatory for debit card transactions but is not available for this card. Transaction declined for regulatory compliance.', 'woo-rede');
                } else {
                    // Para crédito, também sempre decline por segurança
                    $error_message = __('3D Secure authentication is not available for this card. Transaction declined for security compliance.', 'woo-rede');
                }
            }
            
            // Traduzir mensagem de erro se disponível
            $translated_error_message = $this->translateRedeErrorMessage($return_code, $error_message);
            
            // Salvar metadados em caso de erro HTTP
            if ($order) {
                $brand = isset($response_data['brand']['name']) ? $response_data['brand']['name'] : '';
                LknIntegrationRedeForWoocommerceHelper::saveTransactionMetadata(
                    $order, $response_data, $cardData['card_number'], $creditExpiry, $cardData['card_holder'],
                    $installments, $order_total, $order_currency, $brand, $this->pv, $this->token,
                    $reference, $order_id, $capture, $card_type, $cardData['card_cvv'],
                    $this, 
                    $response_data['tid'] ?? '',
                    $response_data['nsu'] ?? '',
                    $response_data['brand']['authorizationCode'] ?? '',
                    $return_code,
                    $translated_error_message
                );
                $order->save();
            }
            
            throw new Exception(esc_html($translated_error_message));
        }

        // Se não há 3DS requerido, verificar se a transação foi aprovada
        if (!isset($response_data['threeDSecure']) && (!isset($response_data['returnCode']) || $response_data['returnCode'] !== '00')) {
            $abecs_enabled = LknIntegrationRedeForWoocommerceAbecsCodes::isAbecsEnabled($this->id);
            $error_message = isset($response_data['returnMessage']) ? $response_data['returnMessage'] : ($abecs_enabled ? __('Transaction declined', 'woo-rede') : __('Transaction declined', 'woo-rede'));
            $return_code = $response_data['returnCode'] ?? 33;
            
            // Traduzir mensagem de erro se disponível
            $translated_error_message = $this->translateRedeErrorMessage($return_code, $error_message);
            
            // Salvar metadados em caso de transação recusada
            if ($order) {
                $brand = isset($response_data['brand']['name']) ? $response_data['brand']['name'] : '';
                LknIntegrationRedeForWoocommerceHelper::saveTransactionMetadata(
                    $order, $response_data, $cardData['card_number'], $creditExpiry, $cardData['card_holder'],
                    $installments, $order_total, $order_currency, $brand, $this->pv, $this->token,
                    $reference, $order_id, $capture, $card_type, $cardData['card_cvv'],
                    $this, 
                    $response_data['tid'] ?? '',
                    $response_data['nsu'] ?? '',
                    $response_data['brand']['authorizationCode'] ?? '',
                    $return_code,
                    $translated_error_message
                );
                $order->save();
            }
            
            throw new Exception(esc_html($translated_error_message));
        }
        
        // Salvar metadados em caso de sucesso (incluindo transações com 3DS)
        if ($order) {
            $brand = isset($response_data['brand']['name']) ? $response_data['brand']['name'] : '';
            LknIntegrationRedeForWoocommerceHelper::saveTransactionMetadata(
                $order, $response_data, $cardData['card_number'], $creditExpiry, $cardData['card_holder'],
                $installments, $order_total, $order_currency, $brand, $this->pv, $this->token,
                $reference, $order_id, $capture, $card_type, $cardData['card_cvv'],
                $this, 
                $response_data['tid'] ?? '',
                $response_data['nsu'] ?? '',
                $response_data['brand']['authorizationCode'] ?? '',
                $response_data['returnCode'] ?? '',
                $response_data['returnMessage'] ?? ''
            );
            $order->save();
        }
        
        return $response_data;
    }

    public function regOrderLogs($orderId, $order_total, $cardData, $transaction, $order, $brand = null): void
    {
        if ('yes' == $this->debug) {
            $tId = null;
            $returnCode = null;
            
            if ($brand === null && $transaction) {
                $brand = null;
                if (is_array($transaction)) {
                    $tId = $transaction['tid'] ?? null;
                    $returnCode = $transaction['returnCode'] ?? null;
                }
                
                if ($tId) {
                    $brand = LknIntegrationRedeForWoocommerceHelper::getTransactionBrandDetails($tId, $this);
                }
            }
            $default_currency = get_option('woocommerce_currency', 'BRL');
            $order_currency = method_exists($order, 'get_currency') ? $order->get_currency() : $default_currency;
            $currency_json_path = INTEGRATION_REDE_FOR_WOOCOMMERCE_DIR . 'Includes/files/linkCurrencies.json';
            $currency_data = LknIntegrationRedeForWoocommerceHelper::lkn_get_currency_rates($currency_json_path);
            $convert_to_brl_enabled = LknIntegrationRedeForWoocommerceHelper::is_convert_to_brl_enabled($this->id);

            $exchange_rate_value = 1;
            if ($convert_to_brl_enabled && $currency_data !== false && is_array($currency_data) && isset($currency_data['rates']) && isset($currency_data['base'])) {
                // Exibe a cotação apenas se não for BRL
                if ($order_currency !== 'BRL' && isset($currency_data['rates'][$order_currency])) {
                    $rate = $currency_data['rates'][$order_currency];
                    // Converte para string, preservando todas as casas decimais
                    $exchange_rate_value = (string)$rate;
                }
            }

            $bodyArray = array(
                'orderId' => $orderId,
                'amount' => $order_total,
                'orderCurrency' => $order_currency,
                'currencyConverted' => $convert_to_brl_enabled ? 'BRL' : null,
                'exchangeRateValue' => $exchange_rate_value,
                'cardData' => $cardData,
                'cardType' => isset($cardData['card_type']) ? $cardData['card_type'] : 'debit',
                'installments' => (isset($cardData['card_type']) && $cardData['card_type'] === 'credit' && isset($cardData['installments'])) ? $cardData['installments'] : null,
                'brand' => isset($tId) && isset($brand) ? $brand['brand'] : null,
                'returnCode' => isset($returnCode) ? $returnCode : null,
            );

            $bodyArray['cardData']['card_number'] = LknIntegrationRedeForWoocommerceHelper::censorString($bodyArray['cardData']['card_number'], 8);

            $orderLogsArray = array(
                'body' => $bodyArray,
                'response' => $transaction
            );

            $orderLogs = json_encode($orderLogsArray);
            $order->update_meta_data('lknWcRedeOrderLogs', $orderLogs);
            $order->save();
        }
    }

    /**
     * Processa retorno do 3DS das URLs simplificadas
     */
    public function handle_3ds_return()
    {
        // Verifica se é um retorno do 3DS
        if (!isset($_GET['3ds']) || !isset($_GET['wc_order']) || !isset($_GET['key'])) {
            return;
        }

        $order_id = intval($_GET['wc_order']);
        $order_key = sanitize_text_field(wp_unslash($_GET['key']));
        $threeds_status = sanitize_text_field(wp_unslash($_GET['3ds']));

        // Valida o pedido
        $order = wc_get_order($order_id);
        if (!$order || $order->get_order_key() !== $order_key) {
            wp_die(esc_html(__('Invalid order or order key.', 'woo-rede')));
            return;
        }

        // Nota: O processamento real dos dados da transação agora é feito pelo webhook 3DS
        // Este método serve apenas para redirecionar o usuário de volta à loja
        
        // Adiciona nota sobre o retorno do 3DS
        if ($threeds_status === 'ok') {
            $order->add_order_note('[' . $this->id . '] ' . __('Customer returned from 3D Secure authentication - Success', 'woo-rede'));
            
            // Redireciona para a página de confirmação em caso de sucesso
            $redirect_url = $order->get_checkout_order_received_url();
        } else {
            $order->add_order_note('[' . $this->id . '] ' . __('Customer returned from 3D Secure authentication - Failure', 'woo-rede'));
            $order->update_status('failed');
            
            // Redireciona para a página de checkout em caso de falha
            $redirect_url = add_query_arg('3ds_error', '1', wc_get_checkout_url());
        }

        wp_safe_redirect($redirect_url);
        exit;
    }

    /**
     * Exibe mensagem de erro 3DS na página de checkout
     */
    public function show_3ds_error_message()
    {
        static $already_shown = false;
        if (!$already_shown && isset($_GET['3ds_error']) && $_GET['3ds_error'] == '1') {
            wc_print_notice(__('Payment failed during 3D Secure authentication. Please try again or use a different payment method.', 'woo-rede'), 'error');
            $already_shown = true;
        }
    }

    /**
     * Formata o nome da bandeira com ícone de imagem (apenas para licença PRO)
     */
    private function formatBrandWithIcon($brandName): string
    {
        if (empty($brandName)) {
            return '';
        }

        // Verificar se tem licença PRO válida
        if (!LknIntegrationRedeForWoocommerceHelper::isProLicenseValid()) {
            // Modo padrão: apenas retorna o nome da bandeira sem formatação
            return esc_html($brandName);
        }

        // Modo PRO: aplicar formatação com ícone
        // Normalizar o nome da bandeira (tudo minúsculo para comparação)
        $normalizedBrand = strtolower(trim($brandName));
        
        // Mapear variações de bandeiras para arquivos de imagem
        $brandMappings = array(
            'visa' => array('visa', 'visa electron', 'visa debit', 'visa credit'),
            'mastercard' => array('mastercard', 'master', 'master card'),
            'amex' => array('american express', 'amex', 'american', 'express'),
            'elo' => array('elo', 'elo credit', 'elo debit'),
            'hipercard' => array('hipercard', 'hiper', 'hiper card'),
            'diners' => array('diners club', 'diners', 'dinners club'),
            'discover' => array('discover', 'discover card'),
            'jcb' => array('jcb', 'jcb card'),
            'aura' => array('aura', 'aura card'),
            'paypal' => array('paypal', 'pay pal')
        );

        // Buscar qual bandeira corresponde ao nome recebido
        $detectedBrand = 'other';
        $displayName = ucfirst($normalizedBrand);
        
        foreach ($brandMappings as $brandKey => $variations) {
            foreach ($variations as $variation) {
                // Verifica se o nome contém a variação ou vice-versa
                if (strpos($normalizedBrand, $variation) !== false || strpos($variation, $normalizedBrand) !== false) {
                    $detectedBrand = $brandKey;
                    $displayName = ucfirst($brandKey);
                    break 2; // Sair dos dois loops
                }
            }
        }

        // Definir o caminho base das imagens
        $imagesPath = plugin_dir_url(INTEGRATION_REDE_FOR_WOOCOMMERCE_FILE) . 'Includes/assets/cardBrands/';
        
        // Nome do arquivo de imagem
        $imageName = $detectedBrand . '.webp';
        
        /* translators: %1$s: image URL, %2$s: image alt text, %3$s: brand name */
        $imageHtml = sprintf(
            '<img src="%s" alt="%s" style="width: 20px; height: auto; margin-right: 5px; vertical-align: middle;" /> %s',
            esc_url($imagesPath . $imageName),
            esc_attr($displayName),
            esc_html($brandName) // Mantém o nome original da bandeira para exibição
        );
        
        return $imageHtml;
    }

    public function displayMeta($order): void
    {
        if ($order->get_payment_method() === 'rede_debit') {
            // Verificar licença PRO no topo para múltiplas verificações
            $isProValid = LknIntegrationRedeForWoocommerceHelper::isProLicenseValid();
            
            // Tentar preencher metadados faltantes usando TID se disponível
            $tid = $order->get_meta('_wc_rede_transaction_id');
            if (!empty($tid)) {
                // Verificar se brand ou reference estão faltando
                $missing_brand = empty($order->get_meta('_wc_rede_transaction_card_brand'));
                $missing_reference = empty($order->get_meta('_wc_rede_transaction_reference'));
                
                if ($missing_brand || $missing_reference) {
                    // Buscar dados completos da transação e preencher metadados faltantes
                    LknIntegrationRedeForWoocommerceHelper::getTransactionCompleteData($tid, $this, $order);
                }
            }
            
            $metaKeys = array(
                '_wc_rede_transaction_environment' => esc_attr__('Environment', 'woo-rede'),
                '_wc_rede_transaction_return_code' => esc_attr__('Return Code', 'woo-rede'),
                '_wc_rede_transaction_return_message' => esc_attr__('Return Message', 'woo-rede'),
                '_wc_rede_transaction_reference' => esc_attr__('Reference', 'woo-rede'),
                '_wc_rede_transaction_id' => esc_attr__('Transaction ID', 'woo-rede'),
                '_wc_rede_transaction_refund_id' => esc_attr__('Refund ID', 'woo-rede'),
                '_wc_rede_transaction_cancel_id' => esc_attr__('Cancellation ID', 'woo-rede'),
                '_wc_rede_transaction_nsu' => esc_attr__('Nsu', 'woo-rede'),
                '_wc_rede_transaction_authorization_code' => esc_attr__('Authorization Code', 'woo-rede'),
                '_wc_rede_transaction_bin' => esc_attr__('Bin', 'woo-rede'),
                '_wc_rede_transaction_last4' => esc_attr__('Last 4', 'woo-rede'),
                '_wc_rede_transaction_card_type' => esc_attr__('Card Type', 'woo-rede'),
                '_wc_rede_transaction_installments' => esc_attr__('Installments', 'woo-rede'),
                '_wc_rede_transaction_holder' => esc_attr__('Cardholder', 'woo-rede'),
                '_wc_rede_transaction_expiration' => esc_attr__('Card Expiration', 'woo-rede'),
                '_wc_rede_transaction_cvv' => esc_attr__('CVV', 'woo-rede'),
            );

            // Adicionar campo da bandeira apenas na versão PRO
            if ($isProValid) {
                $metaKeys['_wc_rede_transaction_card_brand'] = esc_attr__('Brand', 'woo-rede');
            }

            // Usar método personalizado ou padrão baseado na licença PRO
            if ($isProValid) {
                $this->generateMetaTableWithBrandIcon($order, $metaKeys, $this->title);
            } else {
                $this->generateMetaTable($order, $metaKeys, 'Rede');
            }
        }
    }

    /**
     * Método personalizado para exibir metadados com ícone da bandeira
     */
    private function generateMetaTableWithBrandIcon($order, $metaKeys, $title): void
    {
?>
        <h3 style="margin-bottom: 14px;"><?php echo esc_html($title); ?></h3>
        <table>
            <tbody>
                <?php
                foreach ($metaKeys as $meta_key => $label) {
                    $meta_value = $order->get_meta($meta_key);
                    if (! empty($meta_value)) :
                        // Se for o campo da bandeira, formatar com ícone
                        if ($meta_key === '_wc_rede_transaction_card_brand') {
                            $meta_value = $this->formatBrandWithIcon($meta_value);
                        } else {
                            $meta_value = esc_attr($meta_value);
                        }
                ?>
                        <tr>
                            <td style="color: #555; font-weight: bold;"><?php echo esc_attr($label); ?>:</td>
                            <td><?php echo wp_kses_post($meta_value); ?></td>
                        </tr>
                <?php
                    endif;
                }
                ?>
            </tbody>
        </table>
<?php
    }

    /**
     * This function centralizes the data in one spot for ease mannagment
     *
     * @return array
     */
    public function getConfigsRedeDebit()
    {
        $configs = array();

        $configs['basePath'] = INTEGRATION_REDE_FOR_WOOCOMMERCE_DIR . 'Includes/logs/';
        $configs['base'] = $configs['basePath'] . gmdate('d.m.Y-H.i.s') . '.RedeDebit.log';
        $configs['debug'] = $this->get_option('debug');

        return $configs;
    }

    /**
     * Processa as opções administrativas e aplica validação PRO
     * 
     * @return bool
     */
    public function process_admin_options()
    {
        // Obter configurações atuais antes de salvar as novas
        $old_settings = get_option('woocommerce_' . $this->id . '_settings', array());
        $old_pv = isset($old_settings['pv']) ? $old_settings['pv'] : '';
        $old_token = isset($old_settings['token']) ? $old_settings['token'] : '';
        $old_environment = isset($old_settings['environment']) ? $old_settings['environment'] : '';

        // Aplicar validação personalizada antes de salvar
        $this->validate_min_parcels_value();

        $saved = parent::process_admin_options();

        // Verificar se PV ou Token foram alterados
        $new_pv = $this->get_option('pv');
        $new_token = $this->get_option('token');
        
        $new_environment = $this->get_option('environment', 'test');

        // Trocar o ambiente (test<->production) também precisa invalidar o cache:
        // o token de um ambiente não vale no outro, e manter o antigo vivo foi o
        // que mascarou a falha de credencial no relato 18446.
        if ($old_pv !== $new_pv || $old_token !== $new_token || $old_environment !== $new_environment) {
            // Limpar tokens OAuth2 em cache para este gateway em ambos ambientes
            $environments = array('test', 'production');
            
            foreach ($environments as $environment) {
                delete_option('lkn_rede_oauth_token_' . $this->id . '_' . $environment);
            }
        }

        // Se a licença PRO não for válida, resetar campos PRO para valores padrão
        // Se a licença PRO não for válida, forçar valores padrão após o salvamento
        if (!LknIntegrationRedeForWoocommerceHelper::isProLicenseValid()) {
            LknIntegrationRedeForWoocommerceHelper::enforceProFieldDefaults($this->id);

            $option_key = "woocommerce_{$this->id}_settings";
            $current_settings = get_option($option_key, array());

            // Campos PRO que devem ser resetados para valores padrão
            $pro_fields_defaults = array(
                'interest_or_discount' => 'interest',
                'interest_show_percent' => 'yes',
                'installment_interest' => 'no',
                'installment_discount' => 'no',
                'convert_to_brl' => 'no',
                'auto_capture' => 'yes',
                '3ds_template_style' => 'basic',
                'payment_complete_status' => 'processing',
                'abecs_norms' => 'no',
                'hide_card_type_selector' => 'no',
                'show_card_brand_icons' => 'yes',
                'hide_rede_logo' => 'no'
            );

            // Forçar campos PRO básicos para valores padrão
            foreach ($pro_fields_defaults as $field => $default_value) {
                $form_field_name = "woocommerce_{$this->id}_{$field}";

                // Só modifica $_POST se o campo está sendo enviado
                if (isset($_POST[$form_field_name])) {
                    $_POST[$form_field_name] = $default_value;
                }

                // Forçar no banco de dados
                $current_settings[$field] = $default_value;
            }

            // Forçar campos de parcelas para valores padrão
            $max_installments = (int) ($current_settings['max_parcels_number'] ?? 12);

            for ($i = 1; $i <= $max_installments; $i++) {
                $installment_form_field = "woocommerce_{$this->id}_{$i}x";
                $discount_form_field = "woocommerce_{$this->id}_{$i}x_discount";

                // Só modifica $_POST se o campo está sendo enviado
                if (isset($_POST[$installment_form_field])) {
                    $_POST[$installment_form_field] = '0';
                }
                if (isset($_POST[$discount_form_field])) {
                    $_POST[$discount_form_field] = '0';
                }

                // Forçar no banco de dados
                $current_settings["{$i}x"] = '0';
                $current_settings["{$i}x_discount"] = '0';
            }

            // Atualizar as configurações no banco
            update_option($option_key, $current_settings);
        }

        return $saved;
    }

    private function validate_min_parcels_value(): void
    {
        if (isset($_POST['woocommerce_rede_debit_min_parcels_value'])) {
            $min_parcels_value = sanitize_text_field(wp_unslash($_POST['woocommerce_rede_debit_min_parcels_value']));

            // Converter para float para validar se é numérico
            $numeric_value = floatval($min_parcels_value);

            // Validar se é um número válido e maior ou igual a 5
            if (empty($min_parcels_value) || !is_numeric($min_parcels_value) || $numeric_value < 5) {
                // Forçar valor para 5 se for inválido
                $_POST['woocommerce_rede_debit_min_parcels_value'] = '5';

                // Adicionar notificação de erro/aviso para o administrador
                add_action('admin_notices', function() {
                    echo '<div class="notice notice-warning is-dismissible">';
                    echo '<p><strong>' . esc_html__('Rede Debit/Credit:', 'woo-rede') . '</strong> ' . esc_html__('The minimum installment value must be a number greater than or equal to 5. The value has been automatically adjusted to 5.', 'woo-rede') . '</p>';
                    echo '</div>';
                });
            } else {
                // Se for um número válido >= 5, garantir que seja um inteiro
                $int_value = (int) $numeric_value;
                if ($int_value >= 5) {
                    $_POST['woocommerce_rede_debit_min_parcels_value'] = (string) $int_value;
                } else {
                    $_POST['woocommerce_rede_debit_min_parcels_value'] = '5';

                    add_action('admin_notices', function() {
                        echo '<div class="notice notice-warning is-dismissible">';
                        echo '<p><strong>' . esc_html__('Rede Debit/Credit:', 'woo-rede') . '</strong> ' . esc_html__('The minimum installment value must be greater than or equal to 5. The value has been automatically adjusted to 5.', 'woo-rede') . '</p>';
                        echo '</div>';
                    });
                }
            }
        }
    }

    public function initFormFields(): void
    {
        LknIntegrationRedeForWoocommerceHelper::updateFixLoadScriptOption($this->id);

        // Verifica se a licença PRO é válida
        $isProValid = LknIntegrationRedeForWoocommerceHelper::isProLicenseValid();

        $this->form_fields = array(
            'rede' => array(
                'title' => esc_attr__('General', 'woo-rede'),
                'type' => 'title',
            ),
            'enabled' => array(
                'title' => esc_attr__('Enable/Disable', 'woo-rede'),
                'type' => 'checkbox',
                'label' => esc_attr__('Enables payment with Rede', 'woo-rede'),
                'default' => 'no',
                'description' => esc_attr__('Enable or disable the debit and credit card payment method.', 'woo-rede'),
                'desc_tip' => esc_attr__('Check this box and save to enable debit and credit card settings.', 'woo-rede'),
                'custom_attributes' => array(
                    'data-title-description' => esc_attr__('Enable this option to allow customers to pay with debit and credit cards using Rede API with 3D Secure.', 'woo-rede')
                )
            ),
            'title' => array(
                'title' => esc_attr__('Title', 'woo-rede'),
                'type' => 'text',
                'default' => esc_attr__('Pay with Rede Debit and Credit 3DS', 'woo-rede'),
                'description' => esc_attr__('This controls the title which the user sees during checkout.', 'woo-rede'),
                'desc_tip' => esc_attr__('Enter the title that will be shown to customers during the checkout process.', 'woo-rede'),
                'custom_attributes' => array(
                    'data-title-description' => esc_attr__('This text will appear as the payment method title during checkout. Choose something your customers will easily understand, like “Pay with debit and credit card (Rede 3DS)”.', 'woo-rede')
                )
            ),
            'description' => array(
                'title' => __('Description', 'woo-rede'),
                'type' => 'textarea',
                'default' => __('Pay for your purchase with a debit or credit card through Rede with 3D Secure authentication', 'woo-rede'),
                'desc_tip' => esc_attr__('This description appears below the payment method title at checkout. Use it to inform your customers about the payment processing details.', 'woo-rede'),
                'description' => esc_attr__('Payment method description that the customer will see on your checkout.', 'woo-rede'),
                'custom_attributes' => array(
                    'data-title-description' => esc_attr__('Provide a brief message that informs the customer how the payment will be processed. For example: “Your payment will be securely processed by Rede.”', 'woo-rede')
                )
            ),
            'environment' => array(
                'title' => esc_attr__('Environment', 'woo-rede'),
                'type' => 'select',
                'desc_tip' => esc_attr__('Choose between production or development mode for Rede API.', 'woo-rede'),
                'description' => esc_attr__('Choose the environment', 'woo-rede'),
                'custom_attributes' => array(
                    'data-title-description' => esc_attr__('Select "Tests" to test transactions in sandbox mode. Use "Production" for real transactions.”', 'woo-rede')
                ),
                'class' => 'wc-enhanced-select',
                'default' => esc_attr__('test', 'woo-rede'),
                'options' => array(
                    'test' => esc_attr__('Tests', 'woo-rede'),
                    'production' => esc_attr__('Production', 'woo-rede'),
                ),
            ),
            'pv' => array(
                'title' => esc_attr__('PV', 'woo-rede'),
                'type' => 'password',
                'desc_tip' => esc_attr__('Your Rede PV (affiliation number).', 'woo-rede'),
                'description' => esc_attr__('Rede credentials.', 'woo-rede'),
                'custom_attributes' => array(
                    'data-title-description' => esc_attr__('Your Rede PV (affiliation number) should be provided here.', 'woo-rede'),
                    // Marcador lido pelo layout JS: insere o bloco de MCC abaixo
                    // da descrição do PV (ver MccInfo).
                    'data-rede-mcc-info' => '1'
                ),
                'default' => $options['pv'] ?? '',
            ),
            'token' => array(
                'title' => esc_attr__('Token', 'woo-rede'),
                'type' => 'password',
                'desc_tip' => esc_attr__('Your Rede Token.', 'woo-rede'),
                'description' => esc_attr__('Rede credentials.', 'woo-rede'),
                'custom_attributes' => array(
                    'data-title-description' => esc_attr__('Your Rede Token should be placed here.', 'woo-rede')
                ),
                'default' => $options['token'] ?? '',
            ),

            'enabled_soft_descriptor' => array(
                'title' => __('Enable Payment Description', 'woo-rede'),
                'type' => 'checkbox',
                'desc_tip' => esc_attr__('Send a custom payment description to Rede that appears on customer statements. Disable if it causes transaction errors.', 'woo-rede'),
                'description' => __('Enable payment descriptions in the', 'woo-rede') . ' ' . wp_kses_post('<a href="' . esc_url('https://meu.userede.com.br/ecommerce/identificacao-fatura') . '" target="_blank">' . __('Rede Dashboard', 'woo-rede') . '</a>') . ' ' . __('first', 'woo-rede'),
                'custom_attributes' => array(
                    'data-title-description' => esc_attr__('Allow custom payment descriptions to be sent to Rede for customer statement identification.', 'woo-rede')
                ),
                'label' => esc_attr__('Enable custom payment description feature for Rede transactions.', 'woo-rede'),
                'default' => 'no',
            ),

            'soft_descriptor' => array(
                'title' => esc_attr__('Payment Description Text', 'woo-rede'),
                'type' => 'text',
                'desc_tip' => esc_attr__('Enter the custom description (max 20 characters) that will appear on customer credit card statements.', 'woo-rede'),
                'description' => esc_attr__('Custom text displayed on customer statements (maximum 20 characters).', 'woo-rede'),
                'custom_attributes' => array(
                    'data-title-description' => esc_attr__('Custom identifier text for customer credit card statements.', 'woo-rede'),
                    'maxlength' => 20,
                    'merge-top' => "woocommerce_{$this->id}_enabled_soft_descriptor",
                ),
            ),

            'payment_complete_status' => array(
                'title' => esc_attr__('Payment Complete Status', 'woo-rede'),
                'type' => 'select',
                'class' => 'wc-enhanced-select',
                'description' => esc_attr__('Choose what status to set orders after successful payment.', 'woo-rede'),
                'desc_tip' => esc_attr__('Select the order status that will be applied when payment is successfully processed.', 'woo-rede'),
                'default' => 'processing',
                'options' => array(
                    'processing' => esc_attr__('Processing', 'woo-rede'),
                    'completed' => esc_attr__('Completed', 'woo-rede'),
                    'on-hold' => esc_attr__('On Hold', 'woo-rede'),
                ),
                'custom_attributes' => array_merge(array(
                    'data-title-description' => esc_attr__('Choose the status that approved payments should have. "Processing" is recommended for most cases.', 'woo-rede')
                ), !$isProValid ? array('lkn-pro-badge' => 'true') : array())
            ),

            'enabled_fix_load_script' => array(
                'title' => __('Load on checkout', 'woo-rede'),
                'type' => 'checkbox',
                'desc_tip' => esc_attr__('Disable to load the plugin during checkout. Enable to prevent infinite loading errors.', 'woo-rede'),
                'description' => esc_attr__('Select the position where the PIX layout will be displayed on the checkout page.', 'woo-rede'),
                'custom_attributes' => array(
                    'data-title-description' => esc_attr__("This feature controls the plugin's loading on the checkout page. It's enabled by default to prevent infinite loading errors and should only be disabled if you're experiencing issues with the gateway.", 'woo-rede')
                ),
                'label' => __('Load plugin on checkout. Default (enabled)', 'woo-rede'),
                'default' => 'yes',
            ),

            'card' => array(
                'title' => esc_attr__('Card', 'woo-rede'),
                'type' => 'title',
            ),

            'show_card_animation' => array(
                'title'       => esc_attr__('Show animated card', 'woo-rede'),
                'type'        => 'checkbox',
                'label'       => esc_attr__('Show animated card during checkout', 'woo-rede'),
                'description' => esc_attr__('Displays a card with visual animations during the order payment checkout.', 'woo-rede'),
                'desc_tip'    => esc_attr__('Enable to improve the visual experience at checkout.', 'woo-rede'),
                'default'     => 'yes',
                'custom_attributes' => array(
                    'data-title-description' => esc_attr__('Displays a card with visual animations during the order payment checkout.', 'woo-rede'),
                ),
            ),

            'show_card_brand_icons' => array(
                'title'       => esc_attr__('Show card brand icons', 'woo-rede'),
                'type'        => 'checkbox',
                'label'       => esc_attr__('Enable display of card brand icons', 'woo-rede'),
                'description' => esc_attr__('Show or hide card brand icons on the checkout page.', 'woo-rede'),
                'desc_tip'    => esc_attr__('Enable to display card brand icons on the checkout page.', 'woo-rede'),
                'default'     => 'yes',
                'custom_attributes' => array_merge(
                    array('data-title-description' => esc_attr__('Allows you to show or hide card brand icons on the checkout.', 'woo-rede')),
                    !$isProValid ? array('lkn-pro-badge' => 'true') : array()
                ),
            ),

            'hide_rede_logo' => array(
                'title'       => esc_attr__('Hide Rede logo', 'woo-rede'),
                'type'        => 'checkbox',
                'label'       => esc_attr__('Hide the Rede logo shown with the description', 'woo-rede'),
                'description' => esc_attr__('Hides the Rede logo displayed next to the payment method description on the checkout.', 'woo-rede'),
                'desc_tip'    => esc_attr__('By default the Rede logo is shown with the description. Enable to hide it.', 'woo-rede'),
                'default'     => 'no',
                'custom_attributes' => array_merge(
                    array('data-title-description' => esc_attr__('Hides the Rede logo displayed next to the payment method description on the checkout.', 'woo-rede')),
                    !$isProValid ? array('lkn-pro-badge' => 'true') : array()
                ),
            ),

            'card_type_restriction' => array(
                'title' => esc_attr__('Card Type Restriction', 'woo-rede'),
                'type' => 'select',
                'class' => 'wc-enhanced-select',
                'description' => esc_attr__('Choose which card types are accepted for payment. This setting controls whether customers can use credit cards, debit cards, or both.', 'woo-rede'),
                'desc_tip' => esc_attr__('Select the card types that will be accepted during payment processing. This helps control the payment flow based on your business needs.', 'woo-rede'),
                'default' => $isProValid ? 'debit_only' : 'both',
                'options' => array(
                    'debit_only' => esc_attr__('Debit Cards Only', 'woo-rede'),
                    'credit_only' => esc_attr__('Credit Cards Only', 'woo-rede'),
                    'both' => esc_attr__('Both Credit and Debit Cards', 'woo-rede'),
                ),
                'custom_attributes' => array_merge(
                    array(
                        'data-title-description' => esc_attr__('Control which card types customers can use for payment. Choose "Debit Only" for the current debit gateway configuration.', 'woo-rede')
                    ),
                    !$isProValid ? array('lkn-pro-badge' => 'true') : array()
                )
            ),

            'hide_card_type_selector' => array(
                'title' => esc_attr__('Hide Card Type Selector', 'woo-rede'),
                'type' => 'checkbox',
                'label' => esc_attr__('Do not show the card type selector on the checkout', 'woo-rede'),
                'description' => esc_attr__('When enabled, the card type selector is hidden on the checkout. Available only when a single card type is accepted ("Debit Cards Only" or "Credit Cards Only").', 'woo-rede'),
                'desc_tip' => esc_attr__('Hide the card type selector from customers on the checkout page. It is only available when only debit or only credit cards are accepted.', 'woo-rede'),
                'default' => 'no',
                'custom_attributes' => array_merge(array(
                    'data-title-description' => esc_attr__('Hide the card type selector on the checkout. Available only when only debit or only credit cards are accepted.', 'woo-rede'),
                    'merge-top' => "woocommerce_{$this->id}_card_type_restriction",
                ), !$isProValid ? array('lkn-pro-badge' => 'true') : array()),
            ),

            'auto_capture' => array(
                'title' => esc_attr__('Auto Capture', 'woo-rede'),
                'label' => esc_attr__('Enable automatic capture for credit card transactions', 'woo-rede'),
                'type' => 'checkbox',
                'description' => esc_attr__('If disabled, payments will only be authorized and must be captured manually.', 'woo-rede'),
                'desc_tip' => esc_attr__('Allows the transaction to be captured after authentication automatically.', 'woo-rede'),
                'default' => 'yes',
                'custom_attributes' => array_merge(array(
                    'data-title-description' => esc_attr__("Automatically captures the payment once authorized by Rede.", 'woo-rede')
                ), !$isProValid ? array('lkn-pro-badge' => 'true') : array()),
            ),

            '3ds_fallback_behavior' => array(
                'title' => '3DS Comportamento Alternativo',
                'type' => 'select',
                'class' => 'wc-enhanced-select',
                'description' => __('When the card is NOT enrolled in 3DS (returnCode 204), choose “Continue without 3DS” to authorize the transaction even without authentication. Cancelling or timing out the 3DS challenge is ALWAYS declined.', 'woo-rede'),
                'desc_tip' => __('Applies only to cards not enrolled in 3DS. Cancelling/timing out the challenge declines the transaction.', 'woo-rede'),
                'default' => 'decline',
                'options' => array(
                    'decline' => __('Decline transaction (Recommended option)', 'woo-rede'),
                    'continue' => 'Continuar sem 3DS',
                ),
                'custom_attributes' => array(
                    'data-title-description' => __('Card not enrolled in 3DS: “Continue” authorizes without 3DS. Cancelling/timing out the challenge: always declines.', 'woo-rede')
                )
            ),

            '3ds_template_style' => array(
                'title' => esc_attr__('Template Style for Blocks Editor', 'woo-rede'),
                'type' => 'select',
                'class' => 'wc-enhanced-select',
                'description' => esc_attr__('Choose the visual style for the 3D Secure authentication interface. The modern template provides an enhanced user experience with improved design and usability.', 'woo-rede'),
                'desc_tip' => esc_attr__('Select the template style that will be used during 3D Secure authentication. Modern template offers better visual appeal and user experience.', 'woo-rede'),
                'default' => 'basic',
                'options' => array(
                    'basic' => esc_attr__('Basic Template', 'woo-rede'),
                    // O sufixo "(PRO)" só faz sentido sem licença ativa; com PRO
                    // ativo o recurso está liberado e o rótulo fica redundante.
                    'modern' => $isProValid
                        ? esc_attr__('Modern Template', 'woo-rede')
                        : esc_attr__('Modern Template (PRO)', 'woo-rede'),
                    'compact' => $isProValid
                        ? esc_attr__('Compact Template', 'woo-rede')
                        : esc_attr__('Compact Template (PRO)', 'woo-rede'),
                ),
                'custom_attributes' => array_merge(array(
                    'data-title-description' => esc_attr__('Choose between basic and modern 3DS authentication templates. Modern template provides enhanced visual design and better user experience during payment authentication.', 'woo-rede')
                ), !$isProValid ? array('lkn-pro-badge' => 'true') : array())
            ),

            'abecs_norms' => array(
                'title' => esc_attr__('ABECS standard messages', 'woo-rede'),
                'type' => 'checkbox',
                'label' => __('Enable ABECS-standard return messages', 'woo-rede'),
                'default' => LknIntegrationRedeForWoocommerceHelper::isAbecsEnabled($this->id) ? 'yes' : 'no',
                'desc_tip' => esc_attr__('Use the official e.Rede (ABECS) return messages instead of the default messages.', 'woo-rede'),
                'description' => esc_attr__('Default: enabled when the PRO license is active.', 'woo-rede'),
                'custom_attributes' => array_merge(
                    array(
                        'data-title-description' => esc_attr__('Use the official e.Rede (ABECS) return messages. Disable to keep the previous default messages.', 'woo-rede')
                    ),
                    !$isProValid ? array('lkn-pro-badge' => 'true') : array()
                ),
            ),

            'installment' => array(
                'title' => esc_attr__('Installments', 'woo-rede'),
                'type' => 'title',
            ),
            'min_parcels_value' => array(
                'title' => esc_attr__('Value of the smallest installment', 'woo-rede'),
                'type' => 'number',
                'default' => 5,
                'description' => esc_attr__('Set the minimum installment value for credit card payments. Accepted minimum value by REDE: 5.', 'woo-rede'),
                'desc_tip' => esc_attr__('Set the minimum allowed amount for each installment in credit transactions.', 'woo-rede'),
                'custom_attributes' => array(
                    'min' => 5,
                    'step' => 'any',
                    'data-title-description' => esc_attr__('Enter the minimum value each installment must have.', 'woo-rede')
                )
            ),
        );
        
        // Campo livre para o máximo de parcelas. O lojista digita o limite que
        // quiser; valores acima do credenciamento são recusados pela própria
        // Rede na transação. A descrição alerta que o teto vem do PV e pode
        // variar conforme a configuração da conta na Rede.
        $this->form_fields['max_parcels_number'] = array(
            'title' => __('Maximum Number of Installments (Credit Cards Only)', 'woo-rede'),
            'type' => 'number',
            'desc_tip' => esc_attr__('Credit cards only - debit always uses single payment.', 'woo-rede'),
            'custom_attributes' => array(
                'data-merge-top' => 'true',
                'min' => '1',
                'max' => '99',
                'step' => '1',
                'data-title-description' => esc_attr__('Choose the maximum number of installments per order.', 'woo-rede')
            ),
            'description' => esc_attr__('The maximum accepted by Rede is defined by your PV (affiliation) and may vary according to your account settings on Rede.', 'woo-rede'),
            'default' => '12',
        );
        
        $this->form_fields = array_merge($this->form_fields, array(
            'interest_or_discount' => array(
                'title' => esc_attr__('Installment Settings', 'woo-rede'),
                'type' => 'select',
                'class' => 'wc-enhanced-select',
                'options' => array(
                    'interest' => __('Interest', 'woo-rede'),
                    'discount' => __('Discount', 'woo-rede'),
                ),
                'default' => 'interest',
                'desc_tip' => esc_attr__('Select the option interest or discount. Save to continue configuration.', 'woo-rede'),
                'description' => esc_attr__('Allows the user to select discount or interest on credit card installments.', 'woo-rede'),
                'custom_attributes' => array_merge(array(
                    'data-title-description' => esc_attr__("Defines whether the installment will apply interest or offer a discount. Save to load more settings.", 'woo-rede')
                ), !$isProValid ? array('lkn-pro-badge' => 'true') : array()),
            ),
            'interest_show_percent' => array(
                'title' => __('Display interest percentage', 'woo-rede'),
                'label' => __('Display interest percentage.', 'woo-rede'),
                'type' => 'checkbox',
                'description' => __('By enabling this feature, the percentage applied to each installment will be displayed to the customer during checkout.', 'woo-rede'),
                'custom_attributes' => !$isProValid ? array('lkn-pro-badge' => 'true') : array(),
                'default' => 'yes'
            ),
            'installment_interest' => array(
                'title' => __('Interest on installments', 'woo-rede'),
                'type' => 'checkbox',
                'description' => __('Enables payment with interest on installments.', 'woo-rede'),
                'default' => 'no',
                'desc_tip' => esc_attr__('Enable to allow interest to be charged on installment payments.', 'woo-rede'),
                'description' => esc_attr__('Allows payment with interest in installments. Save to continue configuration.', 'woo-rede'),
                'custom_attributes' => array_merge(array(
                    'data-title-description' => esc_attr__("Applies an interest rate to each installment. Use this if you want to charge extra per installment.", 'woo-rede')
                ), !$isProValid ? array('lkn-pro-badge' => 'true') : array()),
            ),
            'installment_discount' => array(
                'title' => __('Discount on installments', 'woo-rede'),
                'type' => 'checkbox',
                'desc_tip' => esc_attr__('Enable to give a discount when the customer chooses to pay in installments.', 'woo-rede'),
                'description' => esc_attr__('Enables payment with discount on installments.', 'woo-rede'),
                'custom_attributes' => array_merge(array(
                    'data-title-description' => esc_attr__("Applies a discount per installment when selected. Useful to encourage multi-payment options.", 'woo-rede')
                ), !$isProValid ? array('lkn-pro-badge' => 'true') : array()),
                'default' => 'no',
            )
        ));

        // Minimum interest field per transaction
        $this->form_fields['min_interest'] = array(
            'title' => __('Minimum Interest', 'woo-rede'),
            'type' => 'number',
            'default' => '0',
            'custom_attributes' => array_merge(array(
                'step' => '0.01',
                'min' => '0',
                'max' => '100',
                'merge-top' => "woocommerce_{$this->id}_installment_interest",
                'data-title-description' => esc_attr__('Minimum interest percentage that will be applied regardless of installment number.', 'woo-rede')
            ), !$isProValid ? array('lkn-pro-badge' => 'true') : array()),
            'description' => __('Minimum interest percentage that will be applied regardless of installment number.', 'woo-rede'),
        );

        // Dynamic fields for each installment
        $max_installments = (int) $this->get_option('max_parcels_number', 12);
        for ($i = 1; $i <= $max_installments; $i++) {
            // Interest field for specific installment
            $this->form_fields["{$i}x"] = array(
                // translators: %d is the number of installments
                'title' => sprintf(__('Interest %dx', 'woo-rede'), $i),
                'type' => 'number',
                'default' => '0',

                'custom_attributes' => array_merge(array(
                    'step' => '0.01',
                    'min' => '0',
                    'max' => '100',
                    'merge-top' => "woocommerce_{$this->id}_installment_interest",
                    // translators: %d is the number of installments
                    'data-title-description' => sprintf(esc_attr__('Interest applied when customer selects to pay in %dx. Leave 0 for no interest.', 'woo-rede'), $i)
                ), !$isProValid ? array('lkn-pro-badge' => 'true') : array()),
                'description' => __('This option defines the interest on the installment as a percentage. Only accepts numbers. For example, for 10% interest, enter 10. Leave it blank or enter zero for an installment without an interest rate.', 'woo-rede'),
            );

            // Discount field for specific installment  
            $this->form_fields["{$i}x_discount"] = array(
                // translators: %d is the number of installments
                'title' => sprintf(__('Discount %dx', 'woo-rede'), $i),
                'type' => 'number',
                'default' => '0',
                'custom_attributes' => array_merge(array(
                    'step' => '0.01',
                    'min' => '0',
                    'max' => '100',
                    'merge-top' => "woocommerce_{$this->id}_installment_discount",
                    // translators: %d is the number of installments
                    'data-title-description' => sprintf(esc_attr__('Discount applied when customer selects to pay in %dx. Leave 0 for no discount.', 'woo-rede'), $i)
                ), !$isProValid ? array('lkn-pro-badge' => 'true') : array()),
                'description' => __('This option defines the discount on the installment as a percentage. Only accepts numbers. For example, for 10% discount, enter 10. Leave it blank or enter zero for an installment without a discount rate.', 'woo-rede'),
            );
        }

        $this->form_fields['developers'] = array(
            'title' => esc_attr__('Developer', 'woo-rede'),
            'type' => 'title',
        );

        $this->form_fields['debug'] = array(
            'title' => esc_attr__('Debug', 'woo-rede'),
            'type' => 'checkbox',
            'label' => esc_attr__('Enable debug logs.', 'woo-rede') . ' ' . wp_kses_post('<a href="' . esc_url(admin_url('admin.php?page=wc-status&tab=logs')) . '" target="_blank">' . __('See logs', 'woo-rede') . '</a>'),
            'default' => 'no',
            'desc_tip' => esc_attr__('Enable transaction logging.', 'woo-rede'),
            'description' => esc_attr__('Enable this option to log payment requests and responses for troubleshooting purposes.', 'woo-rede'),
            'custom_attributes' => array(
                'data-title-description' => esc_attr__("When enabled, all Rede transactions will be logged.", 'woo-rede')
            ),
        );

        if ($this->get_option('debug') == 'yes') {
            $this->form_fields['show_order_logs'] =  array(
                'title' => __('View Order Log', 'woo-rede'),
                'type' => 'checkbox',
                'label' => __('Enables viewing the transaction log within the order.', 'woo-rede'),
                'default' => 'no',
                'desc_tip' => esc_attr__('Useful for quickly viewing payment log data without accessing the system log files.', 'woo-rede'),
                'description' => esc_attr__('Enable this option to log payment requests and responses for troubleshooting purposes.', 'woo-rede'),
                'custom_attributes' => array(
                    'data-title-description' => esc_attr__("Enable this to show the transaction details for Rede payments directly in each order’s admin panel.", 'woo-rede')
                ),
            );
            $this->form_fields['clear_order_records'] =  array(
                'title' => __('Clear Order Logs', 'woo-rede'),
                'type' => 'button',
                'id' => 'validateLicense',
                'class' => 'woocommerce-save-button components-button is-primary',
                'desc_tip' => esc_attr__('Use only if you no longer need the Rede transaction logs for past orders.', 'woo-rede'),
                'description' => esc_attr__('Click this button to delete all Rede log data stored in orders.', 'woo-rede'),
            );
        }

        // Suporte WhatsApp: funcional só no PRO; no plano gratuito fica cinza (badge PRO).
        $this->form_fields['send_configs'] = array(
            'title' => __('WhatsApp Support', 'woo-rede'),
            'type'  => 'button',
            'id'    => 'sendConfigs',
            'description' => __('Enable Debug Mode and click Save Changes to get quick support via WhatsApp.', 'woo-rede'),
            'desc_tip' => '',
            'disabled' => ! $isProValid,
            'custom_attributes' => array_merge(
                array(
                    'merge-top' => "woocommerce_{$this->id}_debug",
                    'data-title-description' => __('Send the settings for this payment method to WordPress Support.', 'woo-rede')
                ),
                ! $isProValid ? array('lkn-pro-badge' => 'true') : array()
            )
        );

        $this->form_fields['transactions'] = array(
            'title' => esc_attr__('Transactions', 'woo-rede'),
            'id' => 'transactions_title',
            'type'  => 'title',
        );

        $customConfigs = apply_filters('integration_rede_for_woocommerce_get_custom_configs', $this->form_fields, array(), $this->id);

        // Seção "Fields": personalização de label/placeholder por layout (PRO).
        $this->form_fields = array_merge($this->form_fields, $this->lknRedeGetFieldsCustomizationFields());

        if (LknIntegrationRedeForWoocommerceHelper::isProLicenseValid()) {
            if (! empty($customConfigs)) {
                $this->form_fields = array_merge($this->form_fields, $customConfigs);
            }
        } else {
            // Licença PRO inativa: replica os campos PRO como fakes interativos (selo PRO).
            $this->form_fields = array_merge($this->form_fields, LknIntegrationRedeForWoocommerceHelper::lknRedeGetFakeProFields($this->id, $customConfigs, array_keys($this->form_fields)));
        }

        // Editor "Fields": o seletor de Layout (3ds_template_style, real) passa a
        // viver aqui, logo após o select "Checkout", e o antigo select "Template"
        // (que só servia ao preview) é removido — evita duplicar a escolha de layout.
        $this->move_layout_field_to_fields_section();
    }

    /**
     * Move os campos da seção "Fields" (select "Checkout" + Layout real
     * 3ds_template_style) para logo após o título Fields e remove o select
     * "Template" (fields_preview_template), que era redundante.
     *
     * Também move, para LOGO ABAIXO do preview, as configurações que afetam o
     * formulário (tipo de cartão, ocultar seletor de tipo e campo do titular).
     * São os MESMOS campos/opções de sempre (mudam de lugar, não de lógica).
     */
    private function move_layout_field_to_fields_section(): void
    {
        $fields = $this->form_fields;

        if (! isset($fields['fields_section'])) {
            return;
        }

        // Campos que vivem dentro da seção Fields, nesta ordem, logo após o título.
        $section_fields = array();
        foreach (array('checkout_type', '3ds_template_style') as $candidate) {
            if (isset($fields[$candidate])) {
                $section_fields[] = $candidate;
            }
        }

        // Configurações que afetam o formulário: exibidas ABAIXO do preview.
        $below_preview_fields = array();
        foreach (array('card_type_restriction', 'hide_card_type_selector', 'show_cardholder_name', 'show_cardholder_name_fake') as $candidate) {
            if (isset($fields[$candidate])) {
                $below_preview_fields[] = $candidate;
            }
        }

        if (empty($section_fields) && empty($below_preview_fields)) {
            return;
        }

        $reordered = array();
        foreach ($fields as $key => $value) {
            if ('fields_preview_template' === $key
                || in_array($key, $section_fields, true)
                || in_array($key, $below_preview_fields, true)) {
                continue; // remove o Template; os campos são reinseridos nas posições-alvo
            }
            $reordered[$key] = $value;
            if ('fields_section' === $key) {
                foreach ($section_fields as $sf) {
                    $reordered[$sf] = $fields[$sf];
                }
            }
            if ('fields_preview' === $key) {
                foreach ($below_preview_fields as $sf) {
                    $reordered[$sf] = $fields[$sf];
                }
            }
        }

        $this->form_fields = $reordered;
    }

    /**
     * Seção "Fields": editor visual (preview + lápis) para personalizar
     * label/placeholder de cada campo de cartão, por layout (Basic/Modern/Compact)
     * e por tipo de checkout (Blocks/Classic). Recurso PRO — sem licença aparece
     * como demonstração e não é persistido (ver enforceProFieldDefaults()).
     *
     * Os valores são persistidos pelos campos ocultos field_label_* /
     * field_placeholder_* (mesmo fluxo de salvamento do WooCommerce).
     *
     * @return array
     */
    private function lknRedeGetFieldsCustomizationFields(): array
    {
        $fields = array();
        $templates = LknIntegrationRedeForWoocommerceHelper::getCheckoutFieldTemplates();
        $defs = LknIntegrationRedeForWoocommerceHelper::getCheckoutFieldDefinitions();
        $modes = array('blocks', 'classic');

        $is_pro = LknIntegrationRedeForWoocommerceHelper::isProLicenseValid();
        $badge = $is_pro ? array() : array('lkn-pro-badge' => 'true');

        $fields['fields_section'] = array(
            'title' => __('Fields', 'woo-rede'),
            'type'  => 'title',
        );

        // Tipo de checkout (Blocos/Gutenberg x Shortcode/Clássico). Define qual
        // preview é exibido para personalizar label/placeholder. O default vem da
        // página de checkout padrão do WooCommerce (has_blocks). Não força o
        // frontend: cada checkout lê os overrides do seu próprio modo.
        $fields['checkout_type'] = array(
            'title'       => __('Checkout', 'woo-rede'),
            'type'        => 'select',
            'class'       => 'wc-enhanced-select',
            'default'     => LknIntegrationRedeForWoocommerceHelper::getDefaultCheckoutMode(),
            'description' => __('Choose which checkout is previewed below so you can edit its labels/placeholders.', 'woo-rede'),
            'desc_tip'    => __('Detected automatically from the WordPress checkout page. Block (Gutenberg) uses floating labels; the classic shortcode shows the label above the input, which allows setting a placeholder.', 'woo-rede'),
            'options'     => array(
                'blocks'  => __('Block (Gutenberg)', 'woo-rede'),
                'classic' => __('Shortcode/Classic', 'woo-rede'),
            ),
            // Título-descrição (frase curta sob o título) + selo "PRO" (quando free).
            // Diferente da 'description' (explicação exibida abaixo do select).
            'custom_attributes' => array_merge(
                array('data-title-description' => __('Select which checkout the preview uses.', 'woo-rede')),
                $badge
            ),
        );

        // (O select "Template" foi removido: o layout é escolhido pelo campo de
        // Layout real, movido para cá em move_layout_field_to_fields_section().)

        // Editor visual (preview dos formulários + lápis de edição).
        $fields['fields_preview'] = array(
            'title'       => __('Preview', 'woo-rede'),
            'type'        => 'lkn_fields_preview',
            'description' => __('Below is the result: the checkout form rendered with the selected checkout and template.', 'woo-rede'),
            'desc_tip'    => __('Click the pencil next to a label or placeholder to edit it, then use "Save changes" to apply.', 'woo-rede'),
            // Recurso PRO: exibe o selo "PRO" no título.
            'custom_attributes' => $badge,
        );

        foreach ($modes as $mode) {
            foreach ($templates as $template => $template_label) {
                foreach ($defs as $field_key => $def) {
                    $fields['field_label_' . $mode . '_' . $template . '_' . $field_key] = array(
                        'type'    => 'lkn_fields_hidden',
                        'default' => $def['label'],
                        'custom_attributes' => array(
                            'data-lkn-field'    => $field_key,
                            'data-lkn-kind'     => 'label',
                            'data-lkn-mode'     => $mode,
                            'data-lkn-template' => $template,
                        ),
                    );

                    // Placeholder existe em todos os templates do clássico e, nos
                    // blocos, apenas no compacto.
                    if (LknIntegrationRedeForWoocommerceHelper::checkoutModeHasPlaceholder($mode, $template) && '' !== (string) $def['placeholder']) {
                        $fields['field_placeholder_' . $mode . '_' . $template . '_' . $field_key] = array(
                            'type'    => 'lkn_fields_hidden',
                            'default' => $def['placeholder'],
                            'custom_attributes' => array(
                                'data-lkn-field'    => $field_key,
                                'data-lkn-kind'     => 'placeholder',
                                'data-lkn-mode'     => $mode,
                                'data-lkn-template' => $template,
                            ),
                        );
                    }
                }
            }
        }

        return $fields;
    }

    /**
     * Campo oculto que persiste um override de label/placeholder (seção Fields).
     *
     * Mantém o mesmo nome/chave dos campos anteriores (field_label_* /
     * field_placeholder_*) para que o salvamento via WooCommerce continue idêntico.
     *
     * @param string $key
     * @param array  $data
     * @return string
     */
    public function generate_lkn_fields_hidden_html($key, $data)
    {
        $field_key = $this->get_field_key($key);
        $defaults  = array('default' => '', 'custom_attributes' => array());
        $data      = wp_parse_args($data, $defaults);
        $value     = $this->get_option($key, $data['default']);

        ob_start();
        ?>
        <tr valign="top" class="lkn-fields-hidden-row" style="display:none;">
            <td colspan="2">
                <input type="hidden"
                    name="<?php echo esc_attr($field_key); ?>"
                    id="<?php echo esc_attr($field_key); ?>"
                    value="<?php echo esc_attr($value); ?>"
                    <?php echo $this->get_custom_attribute_html($data); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> />
            </td>
        </tr>
        <?php
        return ob_get_clean();
    }

    /**
     * Editor visual da seção Fields: renderiza o preview dos formulários do
     * checkout (Blocks/Classic) para cada template.
     *
     * @param string $key
     * @param array  $data
     * @return string
     */
    public function generate_lkn_fields_preview_html($key, $data)
    {
        $field_key = $this->get_field_key($key);
        $gateway_id = $this->id;
        $defaults = array(
            'title'       => '',
            'desc_tip'    => false,
            'description' => '',
            'custom_attributes' => array(),
        );
        $data = wp_parse_args($data, $defaults);

        ob_start();
        ?>
        <tr valign="top" class="lkn-fields-preview-row">
            <th scope="row" class="titledesc">
                <label for="<?php echo esc_attr($field_key); ?>"><?php echo esc_html($data['title']); ?> <?php echo $this->get_tooltip_html($data); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
            </th>
            <td class="forminp">
                <fieldset>
                    <legend class="screen-reader-text"><span><?php echo esc_html($data['title']); ?></span></legend>
                    <input type="text" class="lkn-fields-preview-input" name="<?php echo esc_attr($field_key); ?>" id="<?php echo esc_attr($field_key); ?>" style="display:none;" data-title-description="<?php echo esc_attr($data['description']); ?>" <?php echo $this->get_custom_attribute_html($data); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> />
                    <div class="lkn-fields-editor" data-gateway="<?php echo esc_attr($gateway_id); ?>">
                        <?php include plugin_dir_path(__FILE__) . 'templates/admin/lkn-rede-fields-preview.php'; ?>
                    </div>
                    <?php echo $this->get_description_html($data); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </fieldset>
            </td>
        </tr>
        <?php
        return ob_get_clean();
    }

    public function checkoutScripts(): void
    {
        $plugin_url = plugin_dir_url(LknIntegrationRedeForWoocommerceWcRede::FILE) . '../';
        if ($this->get_option('enabled_fix_load_script') === 'yes') {
            wp_enqueue_script('fixInfiniteLoading-js', $plugin_url . 'Public/js/fixInfiniteLoading.js', array(), '1.0.0', true);
        }

        if (! is_checkout()) {
            return;
        }

        if (! $this->is_available()) {
            return;
        }

        wp_enqueue_style('wc-rede-checkout-webservice');

        // Versão por filemtime: garante que alterações no CSS carreguem sem hard
        // refresh (a versão fixa anterior deixava o browser em cache).
        $rede_css_dir = plugin_dir_path(LknIntegrationRedeForWoocommerceWcRede::FILE) . '../Public/css/';
        $rede_css_ver = function ($rel) use ($rede_css_dir) {
            $path = $rede_css_dir . $rel;
            return '1.0.0.' . (file_exists($path) ? filemtime($path) : '0');
        };

        // CSS do cartão animado só é necessário quando a animação está ligada.
        $lkn_show_card_animation = ('yes' === $this->get_option('show_card_animation', 'yes'));
        if ($lkn_show_card_animation) {
            wp_enqueue_style('card-style', $plugin_url . 'Public/css/card.css', array(), $rede_css_ver('card.css'), 'all');
        }
        wp_enqueue_style('select-style', $plugin_url . 'Public/css/lknIntegrationRedeForWoocommerceSelectStyle.css', array(), $rede_css_ver('lknIntegrationRedeForWoocommerceSelectStyle.css'), 'all');

        // Enfileira CSS específico para débito apenas se não estiver enfileirado
        if (!wp_style_is('rede-debit-style', 'enqueued')) {
            wp_enqueue_style('rede-debit-style', $plugin_url . 'Public/css/rede/LknIntegrationRedeForWoocommerceCardShortcode.css', array(), $rede_css_ver('rede/LknIntegrationRedeForWoocommerceCardShortcode.css'), 'all');
        }

        // Enfileira CSS do template moderno/compacto apenas se o estilo efetivo for
        // "modern"/"compact" (recurso PRO — sem licença ativa get3dsTemplateStyle()
        // força "basic").
        $lkn_template_style = LknIntegrationRedeForWoocommerceHelper::get3dsTemplateStyle($this->id);
        if ('modern' === $lkn_template_style) {
            wp_enqueue_style('lknwoo-modern-template', $plugin_url . 'Public/css/rede/LknIntegrationRedeForWoocommerceModernTemplate.css', array(), $rede_css_ver('rede/LknIntegrationRedeForWoocommerceModernTemplate.css'), 'all');
        } elseif ('compact' === $lkn_template_style) {
            wp_enqueue_style('lknwoo-compact-template', $plugin_url . 'Public/css/rede/LknIntegrationRedeForWoocommerceCompactTemplate.css', array(), $rede_css_ver('rede/LknIntegrationRedeForWoocommerceCompactTemplate.css'), 'all');
            // JS do compacto clássico compilado pelo webpack (npm run build):
            // bandeiras do CAMPO de número + ícones de validade/código.
            $compact_js_rel  = 'Public/js/debitCard/rede/wooRedeDebitCompactCompiled.js';
            $compact_js_path = plugin_dir_path(LknIntegrationRedeForWoocommerceWcRede::FILE) . '../' . $compact_js_rel;
            $compact_js_ver  = '1.0.0' . '.' . (file_exists($compact_js_path) ? filemtime($compact_js_path) : '0');
            wp_enqueue_script('wooRedeDebit-compact-js', $plugin_url . $compact_js_rel, array('jquery'), $compact_js_ver, true);
            wp_localize_script('wooRedeDebit-compact-js', 'redeDebitCompact', array(
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('redeCardNonce'),
                'assets' => array(
                    'visa' => $plugin_url . 'Includes/assets/cardTemplate/visa-icon.svg',
                    'mastercard' => $plugin_url . 'Includes/assets/cardTemplate/mastercard-icon.svg',
                    'elo' => $plugin_url . 'Includes/assets/cardTemplate/elo-icon.svg',
                    'calendar' => $plugin_url . 'Includes/assets/cardTemplate/calendar.svg',
                    'key' => $plugin_url . 'Includes/assets/cardTemplate/key.svg',
                ),
            ));
        }

        // Faixa de bandeiras no TOPO do formulário (todos os layouts clássicos):
        // realça a bandeira conforme o BIN digitado. A faixa existe quando a opção
        // "Show card brand icons" está ligada (renderizada no PHP). NÃO cuida das
        // bandeiras do CAMPO do compacto (essas são do wooRedeDebitCompact).
        $brands_js_rel  = 'Public/js/debitCard/rede/wooRedeDebitBrands.js';
        $brands_js_path = plugin_dir_path(LknIntegrationRedeForWoocommerceWcRede::FILE) . '../' . $brands_js_rel;
        $brands_js_ver  = '1.0.0' . '.' . (file_exists($brands_js_path) ? filemtime($brands_js_path) : '0');
        wp_enqueue_script('wooRedeDebit-brands-js', $plugin_url . $brands_js_rel, array('jquery'), $brands_js_ver, true);
        wp_localize_script('wooRedeDebit-brands-js', 'redeDebitBrands', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('redeCardNonce'),
        ));

        // Botão de finalizar custom (#rede-debit-submit-btn) — recurso PRO. Aparece
        // nos layouts moderno/compacto e também no padrão (quando PRO). É ligado ao
        // botão nativo do WooCommerce (#place_order) por este script compartilhado.
        if (LknIntegrationRedeForWoocommerceHelper::isProLicenseValid()) {
            $submit_js_rel  = 'Public/js/debitCard/rede/wooRedeDebitClassicSubmit.js';
            $submit_js_path = plugin_dir_path(LknIntegrationRedeForWoocommerceWcRede::FILE) . '../' . $submit_js_rel;
            $submit_js_ver  = '1.0.0' . '.' . (file_exists($submit_js_path) ? filemtime($submit_js_path) : '0');
            wp_enqueue_script('wooRedeDebit-classic-submit-js', $plugin_url . $submit_js_rel, array('jquery'), $submit_js_ver, true);
        }

        
        wp_enqueue_script('wooRedeDebit-js', $plugin_url . 'Public/js/debitCard/rede/wooRedeDebit.js', array(), '1.0.0', true);
        // Padronização dos campos de cartão (número/validade/CVC): máscara,
        // filtro de dígitos, inputmode numérico e normalização da validade.
        wp_enqueue_script('rede-card-fields', $plugin_url . 'Public/js/rede-card-fields.js', array(), '1.0.0', true);
        // O cartão animado (jquery.card.js) só é carregado quando habilitado.
        if ($lkn_show_card_animation) {
            wp_enqueue_script('woo-rede-animated-card-jquery', $plugin_url . 'Public/js/jquery.card.js', array('jquery', 'wooRedeDebit-js'), '2.5.0', true);
        }

        wp_localize_script('wooRedeDebit-js', 'wooRedeDebit', array(
            'debug' => defined('WP_DEBUG') && WP_DEBUG,
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('rede_debit_payment_fields_nonce'),
            'showCard' => $lkn_show_card_animation ? 'yes' : 'no',
        ));

        apply_filters('integration_rede_for_woocommerce_set_custom_css', get_option('woocommerce_rede_debit_settings')['custom_css_short_code'] ?? false);
    }

    public function process_payment($order_id)
    {

        if (isset($_POST['rede_card_nonce']) && ! LknIntegrationRedeForWoocommerceHelper::verifyPaymentNonce(sanitize_text_field(wp_unslash($_POST['rede_card_nonce'])), 'redeCardNonce')) {
            wc_add_notice(esc_html__('Your payment session has expired. Please review the order and try again.', 'woo-rede'), 'error');

            return array(
                'result' => 'fail',
                'redirect' => '',
            );
        }

        $order = wc_get_order($order_id);
        // ===== PROTEÇÃO: Bloqueia pagamento se o pedido já foi pago =====
        if ($order->is_paid() || $order->get_meta('_wc_rede_transaction_status') === 'completed') {
            $order->add_order_note(
                '[' . $this->id . '] ' .
                __('Duplicate order attempt.', 'woo-rede')
            );
            $order->save();
            throw new Exception(
                esc_html__('This order has already been paid. It is not possible to process the payment again.', 'woo-rede')
            );
        }
        // ===== FIM PROTEÇÃO =====
        $cardNumber = isset($_POST['rede_debit_number']) ?
            sanitize_text_field(wp_unslash($_POST['rede_debit_number'])) : '';

        $debitExpiry = isset($_POST['rede_debit_expiry']) ? sanitize_text_field(wp_unslash($_POST['rede_debit_expiry'])) : '';

        if (strpos($debitExpiry, '/') !== false) {
            $expiration = explode('/', $debitExpiry);
        } else {
            $expiration = array(
                substr($debitExpiry, 0, 2),
                substr($debitExpiry, -2, 2),
            );
        }

        // Tipo de cartão. Anti-manipulação: recusa (exceção) valores fora de
        // credit/debit ou divergentes da restrição de um único tipo — evita gerar
        // uma transação de crédito/débito indevida a partir de POST adulterado.
        $card_type_restriction = LknIntegrationRedeForWoocommerceHelper::getCardTypeRestriction($this->id);
        $required_card_type = null;
        if ($card_type_restriction === 'credit_only') {
            $required_card_type = 'credit';
        } elseif ($card_type_restriction === 'debit_only') {
            $required_card_type = 'debit';
        }

        $posted_card_type = isset($_POST['rede_debit_card_type']) ? strtolower(sanitize_text_field(wp_unslash($_POST['rede_debit_card_type']))) : '';
        if ('' !== $posted_card_type) {
            if (!in_array($posted_card_type, array('credit', 'debit'), true)) {
                throw new Exception(esc_html__('Invalid card type.', 'woo-rede'));
            }
            if (null !== $required_card_type && $posted_card_type !== $required_card_type) {
                throw new Exception(esc_html__('The selected card type is not accepted by this gateway.', 'woo-rede'));
            }
            $card_type = $posted_card_type;
        } else {
            // Sem valor enviado (ex.: seletor oculto): usa o tipo exigido pela restrição.
            $card_type = (null !== $required_card_type) ? $required_card_type : 'debit';
        }
        
        // Captura o número de parcelas (apenas para crédito)
        $installments = 1;
        if ($card_type === 'credit' && isset($_POST['rede_debit_installments'])) {
            $installments = intval(sanitize_text_field(wp_unslash($_POST['rede_debit_installments'])));
            if ($installments < 1) $installments = 1;
        }

        $cardData = array(
            'card_number' => preg_replace('/[^\d]/', '', sanitize_text_field(wp_unslash($_POST['rede_debit_number']))),
            'card_expiration_month' => sanitize_text_field($expiration[0]),
            'card_expiration_year' => $this->normalize_expiration_year(sanitize_text_field($expiration[1])),
            'card_cvv' => isset($_POST['rede_debit_cvc']) ? sanitize_text_field(wp_unslash($_POST['rede_debit_cvc'])) : '',
            'card_holder' => isset($_POST['rede_debit_holder_name']) ? sanitize_text_field(wp_unslash($_POST['rede_debit_holder_name'])) : '',
            'card_type' => $card_type,
            'installments' => $installments,
        );

        // Recurso PRO: quando o campo do titular está desabilitado, o nome é
        // obtido do pedido (filtro registrado pelo plugin PRO), garantindo o
        // titular correto mesmo sem o campo no checkout.
        $cardData['card_holder'] = apply_filters(
            'integration_rede_for_woocommerce_get_cardholder_name',
            $cardData['card_holder'],
            $this,
            $order
        );

        try {
            $valid = $this->validate_card_number($cardNumber);
            if (false === $valid) {
                $orderId = $order->get_id();
                $order_currency = method_exists($order, 'get_currency') ? $order->get_currency() : get_option('woocommerce_currency', 'BRL');
                
                // Salvar metadados da transação com dados customizados para erro de validação
                $customErrorResponse = LknIntegrationRedeForWoocommerceHelper::createCustomErrorResponse(
                    400,
                    38,
                    __('cardNumber: Required parameter missing', 'woo-rede')
                );
                LknIntegrationRedeForWoocommerceHelper::saveTransactionMetadata(
                    $order, $customErrorResponse, $cardData['card_number'], $debitExpiry, $cardData['card_holder'],
                    $installments, $order->get_total(), $order_currency, '', $this->pv, $this->token,
                    $orderId . '-' . time(), $orderId, $card_type === 'debit' ? true : $this->auto_capture, 
                    $card_type === 'debit' ? 'Debit' : 'Credit', $cardData['card_cvv'],
                    $this, '', '', '', 38, __('CardNumber: Required parameter missing', 'woo-rede')
                );
                $order->save();
                
                throw new Exception(__('Please enter a valid debit/credit card number', 'woo-rede'));
            }

            $valid = $this->validate_card_fields($_POST);
            if (false === $valid) {
                $orderId = $order->get_id();
                $order_currency = method_exists($order, 'get_currency') ? $order->get_currency() : get_option('woocommerce_currency', 'BRL');
                
                // Salvar metadados da transação com dados customizados para erro de validação
                $customErrorResponse = LknIntegrationRedeForWoocommerceHelper::createCustomErrorResponse(
                    400,
                    37,
                    __('CardNumber: Invalid parameter format', 'woo-rede')
                );
                LknIntegrationRedeForWoocommerceHelper::saveTransactionMetadata(
                    $order, $customErrorResponse, $cardData['card_number'], $debitExpiry, $cardData['card_holder'],
                    $installments, $order->get_total(), $order_currency, '', $this->pv, $this->token,
                    $orderId . '-' . time(), $orderId, $card_type === 'debit' ? true : $this->auto_capture,
                    $card_type === 'debit' ? 'Debit' : 'Credit', $cardData['card_cvv'],
                    $this, '', '', '', 37, __('CardNumber: Invalid parameter format', 'woo-rede')
                );
                $order->save();
                
                throw new Exception(__('One or more invalid fields', 'woo-rede'), 500);
            }

            $orderId = $order->get_id();
            $order_total = $order->get_total();
            $decimals = get_option('woocommerce_price_num_decimals', 2);
            $convert_to_brl_enabled = false;
            $default_currency = get_option('woocommerce_currency', 'BRL');
            $order_currency = method_exists($order, 'get_currency') ? $order->get_currency() : $default_currency;

            // Check if BRL conversion is enabled via pro plugin
            $convert_to_brl_enabled = LknIntegrationRedeForWoocommerceHelper::is_convert_to_brl_enabled($this->id);

            // Convert order total to BRL if enabled
            $order_total = LknIntegrationRedeForWoocommerceHelper::convert_order_total_to_brl($order_total, $order, $convert_to_brl_enabled);

            if ($convert_to_brl_enabled) {
                $order->add_order_note(
                    '[' . $this->id . '] ' . sprintf(
                        // translators: %s is the original order currency code (e.g., USD, EUR, etc.)
                        __('Order currency %s converted to BRL.', 'woo-rede'),
                        $order_currency,
                    )
                );
            }

            $order_total = wc_format_decimal($order_total, $decimals);

            try {
                // Salva metadados do cartão antes de enviar a transação (para recuperar no webhook)
                $order->update_meta_data('_wc_rede_card_type', $card_type);
                $order->update_meta_data('_wc_rede_installments', $installments);
                $this->saveCardMetas($order, $cardData);
                
                $order->save();
                
                // Gera a reference UMA ÚNICA VEZ e salva antes da chamada à API
                // A Rede NÃO retorna tid/reference na resposta inicial do 3DS (só no webhook)
                $reference = $orderId . '-' . time();
                
                $transaction_response = $this->process_debit_and_credit_transaction_v2($reference, $order_total, $cardData, $orderId, $order, $order_currency, $debitExpiry);

                // Salva TID se disponível na resposta (só vem em transações sem 3DS)
                if (!empty($transaction_response['tid'])) {
                    $order->update_meta_data('_wc_rede_transaction_id', $transaction_response['tid']);
                    $order->save();
                }

                // Handle 3DS authentication requirement - verificar se tem threeDSecure na resposta
                if (isset($transaction_response['threeDSecure']) && isset($transaction_response['threeDSecure']['url']) && !empty($transaction_response['threeDSecure']['url'])) {
                    
                    // Add order note
                    $order->add_order_note('[' . $this->id . '] ' . __('3D Secure authentication required. Customer redirected to bank authentication.', 'woo-rede'));
                    
                    return array(
                        'result' => 'success',
                        'redirect' => $transaction_response['threeDSecure']['url']
                    );
                } else {
                    // Transação processada - verificar se foi aprovada
                    if (isset($transaction_response['returnCode']) && $transaction_response['returnCode'] === '00') {
                        // Pagamento aprovado sem necessidade de 3DS
                        // Marca como completado (sem 3DS, processamento direto)
                        $order->update_meta_data('_wc_rede_transaction_status', 'completed');
                        
                        $this->process_order_status_v2($order, $transaction_response);
                        $this->regOrderLogs($orderId, $order_total, $cardData, $transaction_response, $order);
                        
                        // Salvar metadados da transação (sucesso)
                        $brand = isset($transaction_response['brand']['name']) ? $transaction_response['brand']['name'] : '';
                        LknIntegrationRedeForWoocommerceHelper::saveTransactionMetadata(
                            $order, $transaction_response, $cardData['card_number'], $debitExpiry, $cardData['card_holder'],
                            $installments, $order_total, $order_currency, $brand, $this->pv, $this->token,
                            $orderId . '-' . time(), $orderId, $card_type === 'debit' ? true : $this->auto_capture,
                            $card_type === 'debit' ? 'Debit' : 'Credit', $cardData['card_cvv'],
                            $this, 
                            $transaction_response['tid'] ?? '',
                            $transaction_response['nsu'] ?? '',
                            $transaction_response['authorizationCode'] ?? '',
                            $transaction_response['returnCode'] ?? '',
                            $transaction_response['returnMessage'] ?? ''
                        );
                        $order->save();
                        
                        if (isset($transaction_response['threeDSecure'])) {
                            // 3DS autenticado sem desafio (frictionless)
                            $order->add_order_note('[' . $this->id . '] ' . __('3D Secure authentication completed without challenge (frictionless).', 'woo-rede'));
                        } else {
                            // Transação aprovada sem autenticação 3D Secure
                            $order->add_order_note('[' . $this->id . '] ' . __('Payment processed successfully without 3D Secure authentication.', 'woo-rede'));
                        }
                        
                        return array(
                            'result' => 'success',
                            'redirect' => $this->get_return_url($order),
                        );
                    } else {
                        // Transação rejeitada
                        // Marca como falha para permitir que o cliente tente novamente
                        $order->update_meta_data('_wc_rede_transaction_status', 'failed');
                        $order->delete_meta_data('_wc_rede_pending_3ds_time');
                        $order->save();
                        
                        $error_message = isset($transaction_response['returnMessage']) ? $transaction_response['returnMessage'] : 'Transaction declined';
                        $return_code = $transaction_response['returnCode'] ?? 33;
                        
                        // Traduzir mensagem de erro se disponível
                        $translated_error_message = $this->translateRedeErrorMessage($return_code, $error_message);
                        
                        // Salvar metadados da transação (erro/rejeição)
                        $customErrorResponse = LknIntegrationRedeForWoocommerceHelper::createCustomErrorResponse(
                            400,
                            $return_code,
                            $translated_error_message
                        );
                        LknIntegrationRedeForWoocommerceHelper::saveTransactionMetadata(
                            $order, $customErrorResponse, $cardData['card_number'], $debitExpiry, $cardData['card_holder'],
                            $installments, $order_total, $order_currency, '', $this->pv, $this->token,
                            $orderId . '-' . time(), $orderId, $card_type === 'debit' ? true : $this->auto_capture,
                            $card_type === 'debit' ? 'Debit' : 'Credit', $cardData['card_cvv'],
                            $this, '', '', '', $return_code, $translated_error_message
                        );
                        $order->save();
                        
                        throw new Exception(esc_html($translated_error_message));
                    }
                }
            } catch (Exception $e) {
                $this->regOrderLogs($orderId, $order_total, $cardData, $e->getMessage(), $order);
                
                throw $e;
            }
        } catch (Exception $e) {
            if ($e->getCode() == 63) {
                add_option('lknIntegrationRedeForWoocommerceSoftDescriptorErrorDebit', true);
                update_option('lknIntegrationRedeForWoocommerceSoftDescriptorErrorDebit', true);
            }

            $this->add_error($e->getMessage());

            return array(
                'result' => 'fail',
                'redirect' => '',
            );
        }

        return array(
            'result' => 'success',
            'redirect' => $this->get_return_url($order),
        );
    }

    /**
     * Traduz mensagens de erro da Rede baseado no código de retorno.
     *
     * Com as normas ABECS habilitadas usa o catálogo oficial e.Rede (inglês).
     * Com as normas desabilitadas mantém as mensagens padrão da v5.4.10 (pt-BR).
     */
    private function translateRedeErrorMessage($returnCode, $originalMessage)
    {
        if (LknIntegrationRedeForWoocommerceAbecsCodes::isAbecsEnabled($this->id)) {
            return LknIntegrationRedeForWoocommerceAbecsCodes::resolveForGateway($this->id, $returnCode, $originalMessage);
        }

        $error_translations = array(
            '200' => __('Authentication completed successfully', 'woo-rede'),
            '201' => __('Authentication not required', 'woo-rede'),
            '202' => __('Cardholder not authenticated', 'woo-rede'),
            '203' => __('Service not enabled. Please contact Rede', 'woo-rede'),
            '204' => __('Cardholder not enrolled in the card network authentication program', 'woo-rede'),
            '220' => __('Transaction request with authentication received. Redirect URL sent', 'woo-rede'),
            '250' => __('Required parameter is missing', 'woo-rede'),
            '251' => __('Invalid parameter format', 'woo-rede'),
            '252' => __('Required parameter is missing', 'woo-rede'),
            '253' => __('Parameter sent with invalid length', 'woo-rede'),
            '254' => __('Invalid parameter format', 'woo-rede'),
            '255' => __('Required parameter is missing', 'woo-rede'),
            '256' => __('Parameter sent with invalid length', 'woo-rede'),
            '257' => __('Invalid parameter format', 'woo-rede'),
            '258' => __('Required parameter is missing', 'woo-rede'),
            '259' => __('Required parameter is missing', 'woo-rede'),
            '260' => __('Required parameter is missing', 'woo-rede'),
            '261' => __('Required parameter is missing', 'woo-rede'),
            '269' => __('ChallengePreference: Invalid parameter format', 'woo-rede'),
            '3000' => __('ColorDepth: Required parameter is missing', 'woo-rede'),
            '3001' => __('DeviceType3ds: Required parameter is missing', 'woo-rede'),
            '3002' => __('JavaEnabled: Required parameter is missing', 'woo-rede'),
            '3003' => __('Language: Required parameter is missing', 'woo-rede'),
            '3004' => __('TimeZoneOffset: Required parameter is missing', 'woo-rede'),
            '3005' => __('ScreenHeight: Required parameter is missing', 'woo-rede'),
            '3006' => __('ScreenWidth: Required parameter is missing', 'woo-rede'),
            '3007' => __('ColorDepth: Invalid parameter length', 'woo-rede'),
            '3008' => __('DeviceType3ds: Invalid parameter length', 'woo-rede'),
            '3009' => __('Language: Invalid parameter length', 'woo-rede'),
            '3010' => __('TimeZoneOffset: Invalid parameter length', 'woo-rede'),
            '3011' => __('ScreenHeight: Invalid parameter length', 'woo-rede'),
            '3012' => __('ScreenWidth: Invalid parameter format', 'woo-rede'),
            '3013' => __('ColorDepth: Invalid parameter format', 'woo-rede'),
            '3014' => __('DeviceType3ds: Invalid parameter format', 'woo-rede'),
            '3015' => __('JavaEnabled: Invalid parameter format', 'woo-rede'),
            '3016' => __('Language: Invalid parameter format', 'woo-rede'),
            '3017' => __('TimeZoneOffset: Invalid parameter format', 'woo-rede'),
            '3018' => __('ScreenHeight: Invalid parameter format', 'woo-rede'),
            '3019' => __('ScreenWidth: Invalid parameter format', 'woo-rede')
        );

        $return_code_str = (string) $returnCode;

        if (isset($error_translations[$return_code_str])) {
            return $error_translations[$return_code_str];
        }

        return $originalMessage;
    }

    /**
     * Salva metadados do cartão censurados no pedido
     */
    private function saveCardMetas($order, $cardData)
    {
        // Dados do cartão censurados
        if (isset($cardData['card_number'])) {
            // Censurar número do cartão - mostrar primeiros 4 e últimos 4 dígitos
            $card_number = $cardData['card_number'];
            $censored_number = substr($card_number, 0, 4) . str_repeat('*', strlen($card_number) - 8) . substr($card_number, -4);
            $order->update_meta_data('_wc_rede_transaction_card_number', $censored_number);
            
            // Extrair e salvar os últimos 4 dígitos separadamente
            $order->update_meta_data('_wc_rede_transaction_last4', substr($card_number, -4));
            
            // Extrair e salvar o BIN (primeiros 6 dígitos)
            $order->update_meta_data('_wc_rede_transaction_bin', substr($card_number, 0, 6));
        }
        
        if (isset($cardData['card_expiration_month'])) {
            // Censurar mês - mostrar apenas o último dígito
            $month = $cardData['card_expiration_month'];
            $order->update_meta_data('_wc_rede_transaction_expiration_month', $month);
        }
        
        if (isset($cardData['card_expiration_year'])) {
            // Censurar ano - mostrar apenas os últimos 2 dígitos
            $year = $cardData['card_expiration_year'];
            $order->update_meta_data('_wc_rede_transaction_expiration_year', $year);
            
            // Salvar data de expiração completa censurada
            $month = isset($cardData['card_expiration_month']) ? $cardData['card_expiration_month'] : '';
            $order->update_meta_data('_wc_rede_transaction_expiration', $month . '/' . $year);
        }
        
        if (isset($cardData['card_cvv'])) {
            // Censurar CVV - mostrar apenas o último dígito
            $cvv = $cardData['card_cvv'];
            $censored_cvv = str_repeat('*', strlen($cvv) - 1) . substr($cvv, -1);
            $order->update_meta_data('_wc_rede_transaction_cvv', $censored_cvv);
        }
        
        if (isset($cardData['card_holder'])) {
            $order->update_meta_data('_wc_rede_transaction_holder', $cardData['card_holder']);
        }
        
        $order->save();
    }

    /**
     * Processa reembolso
     */
    private function process_refund_v2($tid, $amount)
    {
        $access_token = $this->get_oauth_token();
        
        if ($this->environment === 'production') {
            $apiUrl = 'https://api.userede.com.br/erede/v2/transactions/' . $tid . '/refunds';
        } else {
            $apiUrl = 'https://sandbox-erede.useredecloud.com.br/v2/transactions/' . $tid . '/refunds';
        }

        $amount_int = str_replace(".", "", number_format($amount, 2, '.', ''));
        
        $body = array(
            'amount' => (int)$amount_int
        );

        $response = wp_remote_post($apiUrl, array(
            'method' => 'POST',
            'headers' => array(
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $access_token
            ),
            'body' => wp_json_encode($body),
            'timeout' => 60
        ));

        if (is_wp_error($response)) {
            throw new Exception(__('Refund request error: ', 'woo-rede') . esc_html($response->get_error_message()));
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        $response_data = json_decode($response_body, true);
        
        if ($response_code !== 200 && $response_code !== 201) {
            $error_message = __('Refund error', 'woo-rede');
            if (isset($response_data['message'])) {
                $error_message = $response_data['message'];
            } elseif (isset($response_data['errors']) && is_array($response_data['errors'])) {
                $error_message = implode(', ', $response_data['errors']);
            }
            throw new Exception(esc_html($error_message));
        }
        
        return $response_data;
    }

    public function process_refund($order_id, $amount = 0, $reason = '')
    {
        $order = new WC_Order($order_id);
        if ($order->get_payment_method() === 'rede_debit') {
            $totalAmount = $order->get_meta('_wc_rede_total_amount');
            $is_converted = $order->get_meta('_wc_rede_total_amount_is_converted');
            $exchange_rate = $order->get_meta('_wc_rede_exchange_rate');
            $decimals = $order->get_meta('_wc_rede_decimal_value');
            $amount_converted = $order->get_meta('_wc_rede_total_amount_converted');
            $order_currency = method_exists($order, 'get_currency') ? $order->get_currency() : 'BRL';

            if (!empty($order->get_meta('_wc_rede_transaction_canceled'))) {
                $order->add_order_note('[' . $this->id . '] Rede[Refund Error] ' . esc_attr__('Total refund already processed, check the order notes block.', 'woo-rede'));
                $order->save();
                return false;
            }

            if (! $order || ! $order->get_meta('_wc_rede_transaction_id')) {
                $order->add_order_note('[' . $this->id . '] Rede[Refund Error] ' . esc_attr__('Order or transaction invalid for refund.', 'woo-rede'));
                $order->save();
                return false;
            }

            if (empty($order->get_meta('_wc_rede_transaction_canceled'))) {
                $tid = $order->get_meta('_wc_rede_transaction_id');
                $amount = wc_format_decimal($amount, 2);

                // Se conversão está ativa, usa o valor convertido
                if ($is_converted && $exchange_rate) {
                    $amount_brl = floatval($amount) / floatval($exchange_rate);
                    $amount_brl = number_format($amount_brl, (int)$decimals, '.', '');
                    $amount = $amount_brl;
                } else if ($amount == $order->get_total()) {
                    $amount = $totalAmount;
                }

                try {
                    if ($amount > 0) {
                        if (isset($amount) && ($amount > 0 && $amount < $totalAmount) || ($is_converted && $amount > 0 && $amount < $amount_converted)) {
                            $order->add_order_note('[' . $this->id . '] Rede[Refund Error] ' . esc_attr__('Partial refunds are not allowed. You must refund the total order amount.', 'woo-rede'));
                            $order->save();
                            return false;
                        } elseif ($order->get_total() == $amount || ($is_converted && $amount == $amount_converted)) {
                            $refund_response = $this->process_refund_v2($tid, $amount);
                        }

                        update_post_meta($order_id, '_wc_rede_transaction_refund_id', $refund_response['refundId'] ?? '');
                        if (empty($refund_response['cancelId'])) {
                            update_post_meta($order_id, '_wc_rede_transaction_cancel_id', $refund_response['tid'] ?? $tid);
                        } else {
                            update_post_meta($order_id, '_wc_rede_transaction_cancel_id', $refund_response['cancelId']);
                        }
                        update_post_meta($order_id, '_wc_rede_transaction_canceled', true);

                        // Formata o valor conforme moeda
                        if ($is_converted) {
                            $formatted_amount = wc_price($amount, array('currency' => 'BRL'));
                        } else {
                            $formatted_amount = wc_price($amount, array('currency' => $order_currency));
                        }
                        $order->add_order_note('[' . $this->id . '] ' . esc_attr__('Refunded:', 'woo-rede') . ' ' . $formatted_amount);
                        $order->save();
                    } else {
                        $order->add_order_note('[' . $this->id . '] Rede[Refund Error] ' . esc_attr__('Invalid refund amount.', 'woo-rede'));
                        $order->save();
                        return false;
                    }
                } catch (Exception $e) {
                    $order->add_order_note('[' . $this->id . '] Rede[Refund Error] ' . sanitize_text_field($e->getMessage()));
                    $order->save();
                    return false;
                }

                return true;
            }
        } else {
            return false;
        }
    }

    /**
     * Gera opções de parcelas
     */
    public function getInstallments($order_total = 0)
    {
        $installments = array();
        $card_type_restriction = LknIntegrationRedeForWoocommerceHelper::getCardTypeRestriction($this->id);
        
        // Só gera parcelas se permitir crédito
        if ($card_type_restriction === 'credit_only' || $card_type_restriction === 'both') {
            $defaults = array(
                'min_value' => str_replace(',', '.', $this->min_parcels_value),
                'max_parcels' => $this->max_parcels_number,
            );

            $installments_result = wp_parse_args(apply_filters('integration_rede_installments', $defaults), $defaults);

            $min_value = (float) $installments_result['min_value'];
            $max_parcels = (int) $installments_result['max_parcels'];

            // Teto absoluto do plugin: no máximo 99 parcelas, mesmo que a option
            // salva traga um valor maior. O limite real de cada credenciamento
            // continua sendo aplicado pela própria Rede na transação.
            $max_parcels = min(99, $max_parcels);

            // Limita ao menor valor de parcelas permitido entre os produtos do carrinho
            if (function_exists('WC') && WC()->cart && !WC()->cart->is_empty()) {
                foreach (WC()->cart->get_cart() as $cart_item) {
                    $product_id = $cart_item['product_id'];
                    $product_limit = get_post_meta($product_id, 'lknRedeProdutctInterest', true);
                    
                    if ($product_limit !== 'default' && is_numeric($product_limit)) {
                        $product_limit = (int) $product_limit;
                        if ($product_limit > 0 && $product_limit < $max_parcels) {
                            $max_parcels = $product_limit;
                        }
                    }
                }
            }

            for ($i = 1; $i <= $max_parcels; ++$i) {
                // Para 1x à vista, sempre permite mesmo se for menor que o valor mínimo
                if ($i === 1 || ($order_total / $i) >= $min_value) {
                    $customLabel = null; // Resetar a variável a cada iteração
                    $interest = round((float) $this->get_option($i . 'x'), 2);
                    /* translators: %1$d: number of installments, %2$s: installment price */
                    $label = sprintf(__('%1$dx of %2$s', 'woo-rede'), $i, wp_strip_all_tags(wc_price($order_total / $i)));

                    if (($this->get_option('installment_interest') == 'yes' || $this->get_option('installment_discount') == 'yes') && is_plugin_active('rede-for-woocommerce-pro/rede-for-woocommerce-pro.php')) {
                        $customLabel = LknIntegrationRedeForWoocommerceHelper::lknIntegrationRedeProRedeInterest($order_total, $interest, $i, 'label', $this);
                    }

                    if (gettype($customLabel) === 'string' && $customLabel) {
                        $label = $customLabel;
                    }

                    $has_interest_or_discount = (
                        $this->get_option('installment_interest') === 'yes' ||
                        $this->get_option('installment_discount') === 'yes'
                    );

                    $installments[] = array(
                        'num'   => $i,
                        'label' => $label,
                    );
                }
            }
        }
        
        return $installments;
    }

    /**
     * O template de débito (shortcode) já exibe a descrição do gateway no
     * rodapé; não ecoamos de novo no topo do payment_box (evita duplicação).
     */
    protected function shouldEchoDescription(): bool
    {
        return false;
    }

    protected function getCheckoutForm($order_total = 0): void
    {
        $wc_get_template = 'woocommerce_get_template';

        if (function_exists('wc_get_template')) {
            $wc_get_template = 'wc_get_template';
        }

        $session = null;
        // Buscar valor da sessão ao invés de fixar em 1
        $installments_number = 1;
        $card_type = 'debit'; // Valor padrão
        if (function_exists('WC') && WC()->session) {
            // Buscar tipo de cartão da sessão primeiro
            $session_card_type = WC()->session->get('lkn_card_type_rede_debit');
            if (!empty($session_card_type)) {
                $card_type = $session_card_type;
            }
            
            // Buscar parcelas da sessão, mas forçar 1 para débito
            if ($card_type === 'debit') {
                $installments_number = 1;
            } else {
                $session_value = WC()->session->get('lkn_installments_number_rede_debit');
                if (!empty($session_value) && is_numeric($session_value) && $session_value > 0) {
                    $installments_number = intval($session_value);
                }
            }
        }

        // Seleciona o template do checkout clássico conforme o estilo efetivo.
        // 'modern'/'compact' são recursos PRO (get3dsTemplateStyle() força 'basic'
        // sem licença).
        $lkn_template_style = LknIntegrationRedeForWoocommerceHelper::get3dsTemplateStyle($this->id);
        if ('compact' === $lkn_template_style) {
            $lkn_debit_template = 'debitCard/redePaymentDebitCompactForm.php';
        } elseif ('modern' === $lkn_template_style) {
            $lkn_debit_template = 'debitCard/redePaymentDebitModernForm.php';
        } else {
            $lkn_debit_template = 'debitCard/redePaymentDebitForm.php';
        }

        $wc_get_template(
            $lkn_debit_template,
            array(
                'installments' => $this->getInstallments($order_total),
                'installments_number' => $installments_number,
                'card_type_restriction' => LknIntegrationRedeForWoocommerceHelper::getCardTypeRestriction($this->id),
                'hide_card_type_selector' => LknIntegrationRedeForWoocommerceHelper::isHideCardTypeSelectorEnabled($this->id) ? 'yes' : 'no',
                'card_type' => $card_type,
                'show_card_animation' => $this->get_option('show_card_animation', 'yes'),
                'show_card_brand_icons' => $this->get_option('show_card_brand_icons', 'yes'),
                'hide_rede_logo' => $this->get_option('hide_rede_logo', 'no'),
                // Recurso PRO: ocultar o campo do titular no checkout clássico.
                'show_cardholder_name' => $this->isCardholderNameDisabled() ? 'yes' : 'no',
            ),
            'woocommerce/rede/',
            LknIntegrationRedeForWoocommerceWcRede::getTemplatesPath()
        );
    }
}
