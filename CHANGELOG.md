# 5.6.11 - 17/12/26
* Correção: o callback 3DS de falha chega da Rede sem TID (returnCode 64, threeDSecure.returnCode 202) e era rejeitado pela validação de segurança; o pedido ficava sem o motivo real da falha. Agora o callback de falha sem TID é aceito validando a reference persistida e a assinatura do charge-time, e o pedido registra `_wc_rede_transaction_status = failed` com o retorno da Rede.
* Correção: o campo `return_code` do `lkn_rede_transaction_data` repetia a mesma mensagem de `return_message`; agora traz só o código.

# 5.6.10 - 15/12/26
* Segurança: os callbacks 3DS de sucesso e falha agora só atuam em pedido com status pending ou failed. Antes o callback de falha devolvia pedido estornado, cancelado ou concluído para pending, e um pedido estornado pago fora do callback 3DS era aceito de novo pelo callback de sucesso.

# 5.6.9 - 15/12/26
* Segurança: o webhook PIX (listener PRO e legacy) passou a validar a transação server-to-server na API da Rede (TID existente e status `Approved`) antes de marcar o pedido como pago; antes confiava só no payload.
* Correção: o webhook PIX respondia 404 vazio para TID desconhecido; a Rede tratava como falha e reenviava a cada ~2 minutos por até 14 dias, gerando um storm de requisições. Agora responde 200 e guarda cache negativo de 6h por TID desconhecido.
* Correção: a busca de pedido no webhook usava `limit => -1`; passou a usar `limit => 1`, e o TID do payload agora é sanitizado.

# 5.6.8 - 11/12/26
* Segurança: o webhook público de sucesso do 3D Secure passou a exigir que a transação esteja aprovada na Rede e a conferir o valor autorizado contra o valor cobrado no checkout. Antes a validação aceitava estados de autorização que não deveriam concluir o pedido como pago.
* Segurança: a reference gerada no checkout agora é persistida e conferida com `hash_equals` no retorno, e uma assinatura HMAC amarra a reference ao valor cobrado. Qualquer adulteração desses metadados invalida o callback.
* Segurança: o webhook de sucesso recusa pedido já pago (replay) e pedido cujo método de pagamento não é cartão.

# 5.6.7 - 10/12/26
* Correção: o nome do plugin em pt_BR aparecia como "Integração da Rede para WooCommerce" em vez do nome oficial "Rede Itaú Checkout para WooCommerce — Pagamento PIX, Cartão de Crédito e Débito".
* Correção: o aviso de dependência do WooCommerce em pt_BR terminava em "…Debit Disabilitado"; agora o nome do plugin segue o oficial e o aviso fecha em "Débito desativado".
* Correção: o aviso crítico de atualização do PRO em pt_BR dizia "Integração Rede para WooCommerce Pro"; passou a usar o nome oficial do plugin.
* Correção: o readme pt_BR foi realinhado com o README.txt — saíram msgids que não existem mais no readme, entraram os blocos do changelog 5.6.x e os CTAs foram traduzidos (dois deles imprimiam barra invertida por escape duplicado).

# 5.6.6 - 08/12/26
* Correção: token OAuth expirado no cache não é mais reutilizado quando a requisição de token falha por credencial (401 `invalid_client`). O token morto escondia a causa real e a cobrança seguia, gravando um segundo registro de transação no mesmo pedido.
* Correção: trocar o ambiente (sandbox <-> produção) agora limpa o token OAuth em cache do gateway, como já acontecia ao trocar o PV ou o token.
* Correção: o registro de falha do OAuth passa a informar o ambiente real, em vez de sempre "Sandbox".
* Correção: o relatório de transações Rede não lista mais o mesmo pedido duas vezes quando ele tem mais de um registro de transação.
* Correção: o botão "Validar licença" do bloco PRO no plugin gratuito era renderizado desabilitado e sem handler — o lojista via o campo de licença liberado, mas não conseguia validar a chave. Agora o botão fica cinza e sem clique enquanto o campo está vazio, habilita assim que a licença é digitada e valida na hora pela rota `redePRO/validateLicense`, seguindo o fluxo que já existia.
* Correção: o mesmo botão não tinha tooltip de ajuda, ao contrário do botão exibido quando a licença já está salva. O texto de ajuda agora explica a ação do botão.
* Correção: com o plugin PRO ativo e a licença ainda vazia, o plugin gratuito montava um botão "fake" de validar licença que não validava nada — a rota só existe com o PRO carregado. O PRO passou a fornecer sempre o botão real, desabilitado enquanto a chave está vazia e liberado assim que for digitada.
* Correção: o card do botão "Validar licença" aparecia sem o subtítulo. O JS do PRO remove o `for` do label desse botão (para o clique no texto não disparar a validação) e o layout lia o `data-title-description` justamente a partir desse `for`; sem ele o card saía sem descrição. Agora, quando o label não tem `for`, a descrição é lida do próprio input da linha.
* Correção: com o campo de licença vazio o botão de validar voltava ao azul com o texto apagado depois de recarregar a tela. O wp-admin pinta `.components-button.is-primary:disabled` de azul, e o `settings.js` do WooCommerce remove o `disabled` de todo `.woocommerce-save-button` em cada mutação do formulário — o botão de validar carrega essa classe. O botão agora fica cinza, com cursor bloqueado, e o estado é reaplicado depois das mutações do formulário.
* Ajuste: a altura do botão "Validar licença" foi padronizada em 36px entre habilitado e desabilitado, com o mesmo padding, para o botão não mudar de tamanho ao digitar a chave.
* Ajuste: o link "Seja pro" na linha do plugin não é mais gerado quando a licença PRO está ativa.

# 5.6.5 - 08/12/26
* Ajuste: o bloco informativo de MCC abaixo do campo PV foi reescrito e virou de fato informativo. O texto agora define o que é o MCC, explica que algumas atividades têm regras próprias em parte das bandeiras e que a Rede pode recusar a transação com aquela bandeira — as demais seguem normalmente. Saiu a frase "isso não é uma falha do plugin", que levava o lojista a concluir que o problema era dele. O resumo dos detalhes passou a descrever o conteúdo ("Detalhes: MCC, tipo de atividade e bandeiras") e o card saiu do amarelo de alerta para o azul de informação (#72aee6 / #f0f6fc).

# 5.6.4 - 03/12/26
* Correção: a tela do Pix após o pedido quebrava com `wpApiSettings is not defined` — o timer ficava em 0s e o botão "Já paguei o PIX" não habilitava. O script agora declara `wp-api-request` como dependência e tem um fallback próprio para a URL da REST.
* Correção: no celular o QR Code do Pix aparecia pequeno, ocupando cerca de 30% da tela, e o bloco de pagamento encostava nas laterais. O QR agora ocupa a largura disponível e o card ganhou margem e padding laterais, sem estourar a tela.

# 5.6.3 - 01/12/26
* Ajuste: o plugin passa a se chamar "Rede Itaú Checkout for WooCommerce — Payment PIX, Credit Card and Debit", acompanhando a migração do e.Rede para o Itaú Checkout. O slug (`woo-rede`), o text domain e as tags do wp.org continuam os mesmos, então traduções e atualizações não quebram.
* Ajuste: o plugin PRO acompanha o novo nome ("Rede Itaú Checkout for WooCommerce PRO").

# 5.6.2 - 30/11/26
* Ajuste: o máximo de parcelas passa a ser um campo livre (`number`, 1 a 99) nos gateways Rede Crédito e Rede Débito, em vez de uma lista fixa (12x no crédito e 24x no débito). O plugin deixou de impor o próprio teto; quem limita a parcela aceita é o credenciamento (PV) na Rede, na hora da transação. O limite salvo é travado em 99 mesmo que a option venha maior.
* Ajuste: a descrição abaixo do campo alerta que o teto vem do PV (afiliação) e pode variar conforme as configurações da conta na Rede.
* Correção: o checkout em Blocos (crédito e débito) respeita o mesmo teto de 1 a 99 do checkout por shortcode, em vez de repassar a option crua.

# 5.6.1 - 25/11/26
* Correção: os juros do parcelamento ficavam travados na taxa de 1x nos gateways Rede Crédito e Rede Débito, qualquer que fosse a parcela escolhida. Ao remover o maxiPago na 5.6.0 saíram o `}` de `resetInstallmentSelects()` e a declaração de `lknRedeDebitCardRender()` em `wooRedeDebit.js` (e de `lknRedeCreditCardRender()` em `wooRedeCredit.js`); o script morria com `ReferenceError` antes de registrar o listener da parcela, então a sessão nunca era atualizada. Agora a troca de parcela volta a gravar a sessão e o checkout aplica a taxa correta de 1x a 12x.
* Novo: cobertura de testes para o parcelamento dos dois gateways (JS executando os arquivos reais em DOM simulado e PHP validando o contrato do AJAX `lkn_update_installment_session`), além do workflow que roda a suíte em push e pull request.
* Ajuste: o pacote `.zip` e o envio ao WordPress.org passam a levar apenas o `.pot`; `.po` e `.mo` continuam versionados no repositório.

# 5.6.0 - 23/11/26
* Remoção: os gateways maxiPago (crédito e débito) saem do plugin. A Rede encerrou a plataforma em 15/10/2026, então só os gateways da Rede (crédito, débito, PIX, Google Pay e Apple Pay) seguem com suporte. Lojas que ainda usavam maxiPago precisam migrar para os gateways da Rede.
* Remoção: junto com os gateways, saem o aviso de descontinuação, as telas de configuração, os scripts e estilos de checkout, o webhook `maxipagoDebitListener` e as strings de tradução correspondentes.
* Novo: aviso no painel confirmando que os gateways maxiPago foram removidos, com o mesmo layout do aviso anterior (ícone, nome do plugin, selo e botão para as configurações da Rede). Aparece só para lojas que tinham credenciais maxiPago salvas, é dispensável e a dispensa é independente da do aviso de descontinuação.

# 5.5.7 - 19/11/26
* Ajuste: o gateway Apple Pay (`rede_apple_pay`, do plugin PRO) entra nas listas deste plugin gratuito — tela de configuração do gateway, prefixo das notas do pedido, bloco informativo de MCC junto do campo PV e, no admin, as duas listas de seções em JavaScript (o card da Link Nacional e o aviso de campos PRO). Sem isso a tela do novo gateway ficava sem o card e sem o bloco de MCC.
* Ajuste: os scripts `admin.js` e `admin-card.js` passaram a usar cache-bust por `filemtime` (como o script de layout já fazia), para que mudanças nas listas de gateways não fiquem presas no cache do navegador.

# 5.5.6 - 18/11/26
* Novo: aviso no painel sobre a descontinuação da maxiPago. A plataforma foi encerrada pela Rede em 15/10/2026 e apenas os gateways da Rede (crédito, débito, PIX e Google Pay) continuam com suporte; os gateways maxiPago do plugin serão removidos em 23/11/2026. O aviso aparece uma única vez, só para lojas com credenciais maxiPago salvas, e pode ser dispensado.
* Novo: bloco informativo sobre os programas de monitoramento das bandeiras (MCC) abaixo da descrição do campo PV, nos gateways de crédito, débito, PIX e Google Pay. Atividades como farmácias, tabacarias, loterias, jogos de habilidade, cyberlockers, plataformas de negociação financeira e transações P2P exigem cadastro na Visa, Mastercard e/ou Amex; sem ele a Rede recusa a transação e o problema não é do plugin.

# 5.5.5 - 20/10/26
* Correção: pagamento não era enviado à Rede quando o cliente criava a conta durante a finalização da compra (checkout de convidado desabilitado). O WooCommerce faz login no meio do request e invalidava o nonce do formulário do gateway, que abortava em silêncio — o pedido ficava pendente e a página apenas recarregava. Agora o nonce é aceito nos dois contextos e, em caso de sessão realmente expirada, o cliente recebe um aviso.
* Correção: mesma falha de nonce nos gateways de débito da Rede e de crédito/débito do maxiPago.

# 5.5.4 - 13/10/26
* Novo: opção "Show animated card" no gateway de Crédito da Rede, permitindo ligar/desligar o cartão animado no checkout (antes era sempre exibido).
* Correção: o cartão animado do checkout não gera mais erro no console quando a biblioteca `jquery.card` é carregada por outro gateway (ex.: Cielo) com a animação do Rede desligada.

# 5.5.3 - 09/10/26
* Segurança: o webhook de débito maxiPago agora valida a transação server-to-server na Reports API do maxiPago antes de alterar o status do pedido (antes confiava no corpo não assinado da notificação).
* Segurança: o webhook de falha do 3D Secure não ignora mais a checagem de autenticidade quando o parâmetro `tid` está ausente; a requisição é rejeitada a menos que a transação seja validada server-to-server na API da Rede.

# 5.5.2 - 05/10/26
* Correção: loop infinito de redirecionamento (ERR_TOO_MANY_REDIRECTS) quando outro plugin LKN também abre sua tela de onboarding na mesma requisição.
* Correção: o botão de fechar (✕) da tela de atualização do PRO agora dispensa o aviso definitivamente.
* Correção: o botão "Atualizar plugin PRO" não interfere mais em outro gateway LKN quando ambos estão ativos (global de JS e handler de clique isolados por plugin).
* Correção: os gateways de cartão (Rede Crédito, Maxipago Crédito e Maxipago Débito) não recusam mais cartões com validade futura (MM/AA era interpretada como dia/mês pelo strtotime legado; agora usam a mesma regra mês/ano já aplicada ao Débito).

# 5.5.1 - 01/10/26
* Correção: validação da validade do cartão no débito (MM/AA lida corretamente).
* Ajuste: tela de atualização do PRO (card de sucesso/erro e remoção de notices de terceiros).
* Ajuste: link do grupo de suporte e limpeza de metadados de notificação do PRO no uninstall.

# 5.5.0 - 29/09/2026
* Ajuste: Logs dos gateways adequados às normas ABECS.
* Ajuste: Textos do analytics ajustados para tradução.
* Novo: recursos PRO replicados como campos de demonstração (selo PRO) no plano gratuito, com aviso e sem gravar nas opções reais.
* Ajuste: restrição de tipo de cartão passa a ser recurso PRO (sem licença, aceita crédito e débito).
* Ajuste: exibição dinâmica de juros/desconto e limite de parcelas (campos reais e de demonstração).
* Ajuste: botões de suporte ao WhatsApp e de validação de licença exibidos também no plano gratuito (decorativos).
* Novo: layout compacto do débito (shortcode e Blocos) e opção de template compacto (básico/moderno/compacto).
* Novo: editor visual na seção "Fields" com preview do checkout por tipo (Blocos/Shortcode) e edição de rótulos e placeholders por layout (PRO).
* Novo: imagens de layout por tipo de checkout, com ampliação em galeria (lightbox do WordPress).
* Ajuste: padronização dos campos e do botão de finalizar; placeholder dos inputs em cinza.

# 5.4.10 - 26/08/2026
* Ajuste: Cancelamento ou timeout no desafio 3D Secure agora recusa a transação (onFailure sempre "decline").
* Ajuste: Cartões não registrados no 3DS (returnCode 204) são reenviados sem 3DS quando "Continuar sem 3DS" está habilitado.
* Correção: Falha na validação de segurança do webhook 3DS agora redireciona ao checkout e registra nota no pedido.

# 5.4.9 - 17/08/2026
* Ajuste: Validação da rota de webhook.

# 5.4.8 - 14/08/2026
* Ajuste: Mudança no texto de notificação ao detectar pagamento com frictionless no 3DS.
  
# 5.4.7 - 10/08/2026
* Segurança: Validação server-to-server no webhook PIX FREE (redePixListenerLegacy) para prevenir webhook forgery não autenticado.

# 5.4.6 - 28/07/2026
* Ajuste de sanitização de componentes.
  
# 5.4.5 - 28/07/2026
* Ajuste na tentativa de pagamento duplicado.

# 5.4.4 - 03/06/2026
* Ajuste nas notas customizadas.
* Ajuste na mudança do status do pedido.

# 5.4.3 - 28/05/2026
* Ajuste na lógica dos logs com erro no 3DS.

# 5.4.2 - 21/05/2026
* Migração do hook de cancelamento do pedido para versão PRO.

# 5.4.1 - 24/04/2026
* Ajuste nas parcelas com cupom.
* Mudança do tipo do campo do Order ID: Texto -> Link.

# 5.4.0 - 27/03/2026
* Novo sistema de exportação de planilha (PRO).
* Ajuste na notificação do plugin de antifraude.

# 5.3.3 - 16/03/2026
* Correção de variáveis indefinidas $order_currency e $orderId no método de pagamento via crédito da Rede.

# 5.3.2 - 16/03/2026
* Ajuste ao detectar o campo require na página de configuração.

# 5.3.1 - 09/03/2026
* Adição do ícone da rede.

# 5.3.0 - 24/02/2026
* Adição do novo método de pagamento Google Pay.

# 5.2.0 - 12/02/2026
* NOVO Tabela de transações da Rede.
* NOVO Sistema de envio de credenciais para o suporte.

# 5.1.7 - 30/01/2026
* Adição do campo de referência às notas do pedido.

# 5.1.6 - 28/01/2026
* Ajuste de vulnerabilidade na rota de deleção de logs.
* Adição de link de CHANGELOG na página de plugin.

# 5.1.5 - 26/01/2026
* Ajuste na obtenção da bandeira do cartão nas notas do pedido.

# 5.1.4 - 19/01/2026
* Ajuste no tamanho da variavel de referencia do pedido.

# 5.1.3 - 16/01/2026
* Correção em erros encontrados pelo Wordpress.

# 5.1.2 - 04/12/2025
* Novo sistema de cron ligado a versão PRO do plugin.

# 5.1.1 - 30/12/2025
* Lançamento do 3DS.

# 5.1.0 - 04/12/2025
* Novo sistema de requisição via 3DS no débito da Rede.

# 5.0.0 - 17/11/2025
* Novo sistema de requisições da Rede (V2).
* Melhoria na label das parcelas.
* Sistema de cron para verificação automática de pagamentos PIX.
* Otimização de scripts JavaScript para melhor performance.
* Reset automático de parcelas em mudanças do carrinho.

# 4.1.9 - 25/11/2025
* Ajuste na parcela quando é à vista.

# 4.1.8 - 24/11/2025
* Correção no valor minimo por parcela.

# 4.1.7 - 24/11/2025
* Correção na geração do select das parcelas.

# 4.1.6 - 24/11/2025
* Correção no select de parcelar ao selecionar um novo frete.
* Correção nas min das parcelas.

# 4.1.5 - 14/11/2025
* Correção em titulo e imagens do plugin.

# 4.1.4 - 07/11/2025
* Ajuste no limite de parcelas por produto.
* Ajuste no calculo final das parcelas de pagamento.

# 4.1.3 - 05/11/2025
* Correção em calculos de taxas.

# 4.1.2 - 04/11/2025
* Novos atributos customizados de configuração.

# 4.1.1 - 30/10/2025
* Correção em calculo de parcelas no formulário por shortcode.

# 4.1.0 - 08/10/2025
* Novo estilo nas configurações dos gateways.
* Descrições mais detalhadas nas configurações.

# 4.0.9 - 09/10/2025
* Correção em exibição de icones.

# 4.0.8 - 22/09/2025
* Correção em calculo de impostos nas parcelas.

# 4.0.7 - 19/09/2025
* Correção em lançamento de versão.

# 4.0.6 - 15/09/2025
* Correção na rota do PIX.

# 4.0.5 - 15/09/2025
* Correção na rota do PIX.

# 4.0.4 - 15/09/2025
* Correção em atualização de valors das parcelas.
* Correção nos reembolsos dos pagamentos.
* Correção no endpoint da rota de verificação de PIX.

# 4.0.3 - 12/09/2025
* Correção em função de reembolso.

# 4.0.2 - 08/09/2025
* Atualização nos links de venda.
* Correção no textdomain do plugin.
* Icone do plugin nas confgurações do gateway

# 4.0.2 - 09/09/2025
* Correção em atualização de valors das parcelas.

# 4.0.1 - 03/09/2025
* Correção no calculo das parcelas no modo legacy.

# 4.0.0 - 25/08/2025
* Adição do campo de conversão de moeda.
* Correções de bugs e warnings.

# 3.11.0 - 23/07/2025
* Adição de configuração PRO para exibir botão "Finalizar e Gerar PIX" no checkout.
* Adição de links nas configurações para direcionar o usuário para documentações e tutoriais.
* Correção em exibição de texto de avaliação do plugin.

# 3.10.1 - 07/05/2025
- Correção em descrição dos métodos de pagamento.

# 3.10.0 - 08/07/2025
* Adição de compatibilidade com informação de juros ou desconto no checkout.

# 3.9.3 - 13/06/2025
* Mudança no feedback do logs do método de pagamento do Rede.

# 3.9.2 - 06/06/2025
* Correção na URL de verificação do PIX.

# 3.9.1 - 02/06/2025
* Correção em limite de parcelas por produto.
* Correção em exibição de logs no pedido.

# 3.9.0 - 15/05/2025
* Adição de compatibilidade com configuração PRO para adicionar desconto na parcela.
* Adição de compatibilidade com configuração PRO para definir o valor mínimo para parcelas sem juros.

# 3.8.0 - 08/05/2025
- Adição de configuração para exibir logs dentro dos pedidos.
- Correção em lógica do valor de parcela minima.

# 3.7.5 - 07/05/2025
- Correção em pagamento de débito com Maxipago.

# 3.7.4 - 06/05/2025
- Correção no reembolso de pagamento.
- Correção no action de lançamento de plugin.

# 3.7.3 - 06/05/2025
- Correção no reembolso de pagamento.

# 3.7.2 - 08/04/2025
- Atualização de "Tested up to" para a versão mais recente do WordPress.

# 3.7.1 - 18/03/2025
- Correção em requisição de débito com Maxipago.

# 3.7.0 - 11/03/2025
- Adição de validação 3DS para pagamentos de débito com Maxipago;
- Adição de endpoint para receber notificações no método de débito com Maxipago.

# 3.6.4 - 27/02/2025
- Correção campos do MaxiPago;
- Correção de reconhecimento do retorno MaxiPAgo;
- Adição de conversão do valor total da compra.

# 3.6.3 - 24/02/2025
- Correção configurações quando o plugin PRO está desativado.

# 3.6.2 - 03/02/2025
- Correção em validação do campo de CVV.

# 3.6.1 - 24/01/2025
- Correção de configuração.

# 3.6.0 - 24/01/2025
- Novo modo de pagamento via pix(rede).
- Adição do notice de donwloado do plugin: fraud-detection-for-woocommerce.
- Adição de mensagem de avaliação do plugin no footer.

# 3.5.3 - 14/01/2025
- Correção de valor total do pedido quando exitem taxas de entrega.

# 3.5.2 - 18/12/2024
- Correção de erro fatal em chamada de função de tradução.

# 3.5.1 - 13/12/2024
- Correção de segurança no CVV do cartão(Debito e crédito).

# 3.5.0 - 05/12/2024
- Atualização em versão do SDK;
- Adição de cartão animado no checkout do editor de blocos WooCommerce.

# 3.4.3 - 11/11/2024
- Correção de avisos de atributos indefinidos;
- Correção de declaração de compatibilidade para editor de blocos WooCommerce;
- Melhoria de tratamento de varáveis de pagamento.

# 3.4.2 - 08/11/2024
- Alteração em layout das configurações do administrador.

# 3.4.1 - 24/10/2024
- Alteração em lógica de script de notificações.

# 3.4.0 - 18/10/2024
- Correção de erros de compatibilidade com editor por blocos do woocommerce;
- Alteração em textos de hospedagem gratuita;
- Alteração em layout das configurações do administrador;
- Adição de configuração para desabilitar o campo de softdescriptor;
- Adição da informação de bandeira do cartão nas informações do pedido.

# 3.3.2 - 01/10/2024
- Correção em campo de CPF do plugin de campos brasileiros.

# 3.3.1 - 25/09/2024
- Correção em exibição de parcelas;

# 3.3.0 - 03/09/2024
- Adição de compatibilidade com novas configurações do plugin PRO;
- Adição de configuração para alterar status dos pedidos pagos.

# 3.2.0 - 06/08/2024
- Adição de configurações do Rede PRO como apenas leitura;
- Adição de configuração para carregar o script de correção de carregamento infinito.

# 3.1.3 - 30/07/2024
- Melhoria no carregamento de scripts;
- Correção de validação de campos gerando novos pedidos.

# 3.1.2 - 23/07/2024
* Correção de traduções não reconhecidas;
* Correção de geração de pedidos inválidos;
* Ajustes na validação de campos;
* Otimização de código.

# 3.1.1 - 22/07/2024
* Correção em scripts da animação do cartão.

# 3.1.0 - 16/07/2024
* Adição de compatibilidade com o plugin PRO.
* Adicionada opção de compatibilidade para carregar CSS legado.
* Adicionado botão facilitado para ver logs da transação;
* Correção de bug de issuer;
* Correção de bug de reembolso;
* Correção de bug de transação não sendo capturada de forma automática;
* Correção de bug de renderização de campos na página de finalização de compra;

# 3.0.5 - 29/05/2024
* Correção de função para fazer o reembolso de pedidos.

# 3.0.4 - 24/05/2024
* Correção de looping para criar animação de cartão.

# 3.0.3 - 23/05/2024
* Correção de erros em função para salvar o total da compra.

# 3.0.2 - 22/05/2024
* Correção de erros de layout de método de pagamento no checkout.

# 3.0.1 - 21/05/2024
* Correção de erros no método de pagamento no checkout.

# 3.0.0 - 09/05/2024
* Refatoração completa do plugin para arquitetura orientada a objetos;
* Adição da opção de débito para pagamentos com Rede;
* Adição de Maxipago para métodos de pagamento.

# 2.1.0 - 05/12/2020
* Atualização das informações de compatibilidade;
* Correção do ID do pedido;
* Implementação de filtro de parcelamento;
* Implementação de um filtro para exibir os dados da Rede na página do pedido apenas se este for o método de pagamento utilizado;
* Melhorias no layout do cartão na página de checkout.

# 2.0.2 - 23/05/2020
* Atualização das informações de compatibilidade;
* Correção do ID do pedido.

# 2.0.1 - 04/05/2020
* Atualização das informações de compatibilidade;
* Correção da internacionalização das mensagens de erro na página de checkout.

# 2.0.0 - 02/11/2019
* Correção da exibição do número de parcelas;
* Ajuste do placeholder do ano na expiração do cartão;
* Internacionalização e tradução do plugin para pt_BR;
* Inclusão de ícones de bandeiras de cartões de crédito;
* A data de expiração agora aceita 2 ou 4 dígitos para o ano;
* Sanitização dos campos de entrada.

