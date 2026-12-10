/**
 * Sincroniza o botão "Validar licença" com o campo de licença.
 *
 * O plugin PRO emite sempre o botão real (`woocommerce_{gateway}_validate_license`),
 * nascendo `disabled` quando a chave ainda está vazia. O clique e a requisição
 * ficam com o JS do próprio PRO — aqui só ligamos/desligamos o botão conforme o
 * campo tem conteúdo, para o lojista poder validar na hora, sem recarregar.
 *
 * Antes, com a chave vazia o PRO não emitia botão nenhum e o plugin gratuito caía
 * num botão "fake" inerte, que nunca validava (a rota só existe com o PRO).
 *
 * Detalhe que quebrava o estado no refresh: o `settings.js` do WooCommerce faz
 * `$('.woocommerce-save-button').removeAttr('disabled')` em qualquer mudança do
 * formulário e num MutationObserver do `#mainform`. O botão de validar carrega
 * essa classe, então o `disabled` que o PHP emite era removido e o botão voltava
 * ao azul do `.components-button.is-primary` com o campo ainda vazio. Por isso
 * aqui o estado também é reaplicado em mutação e o clique com campo vazio é
 * bloqueado — `aria-disabled` sozinho não impede clique.
 */
(function () {
  'use strict'

  var DISABLED_CLASS = 'lkn-validate-disabled'

  function getSection() {
    try {
      return new URLSearchParams(window.location.search).get('section')
    } catch (error) {
      return null
    }
  }

  function isEmpty(input) {
    return '' === (input.value || '').replace(/\s+/g, '')
  }

  // Idempotente de propósito: escrever o MESMO valor num atributo gera novo
  // MutationRecord, então repetir a escrita num observer que escuta atributos
  // entra em loop e trava a página. Só mexe no que realmente difere.
  function syncState(input, button) {
    if (isEmpty(input)) {
      if (!button.disabled) {
        button.disabled = true
      }
      // aria-disabled sobrevive ao removeAttr('disabled') do WooCommerce e é o
      // que mantém o cinza pelo CSS quando o atributo nativo é removido.
      if ('true' !== button.getAttribute('aria-disabled')) {
        button.setAttribute('aria-disabled', 'true')
      }
      if (!button.classList.contains(DISABLED_CLASS)) {
        button.classList.add(DISABLED_CLASS)
      }
      return
    }

    if (button.disabled) {
      button.disabled = false
    }
    if (button.hasAttribute('aria-disabled')) {
      button.removeAttribute('aria-disabled')
    }
    if (button.classList.contains(DISABLED_CLASS)) {
      button.classList.remove(DISABLED_CLASS)
    }
  }

  function wire() {
    var section = getSection()

    if (!section || !document.getElementById) {
      return
    }

    // Só existe o que validar quando o campo real de licença está na tela.
    // Sem o PRO o formulário mostra `license_fake`, que não tem rota.
    var input = document.getElementById('woocommerce_' + section + '_license')

    if (!input) {
      return
    }

    var button = document.getElementById('woocommerce_' + section + '_validate_license')

    if (!button || button.getAttribute('data-lkn-synced') === 'true') {
      return
    }

    button.setAttribute('data-lkn-synced', 'true')

    syncState(input, button)

    input.addEventListener('input', function () {
      syncState(input, button)
    })
    input.addEventListener('change', function () {
      syncState(input, button)
    })

    // Bloqueia a validação de uma chave vazia: com o campo vazio o botão nem
    // deveria reagir, mas o WooCommerce reabilita .woocommerce-save-button.
    button.addEventListener('click', function (event) {
      if (isEmpty(input)) {
        event.preventDefault()
        event.stopImmediatePropagation()
        syncState(input, button)
      }
    }, true)

    // O WooCommerce remove o atributo `disabled` em qualquer mutação de nós do
    // formulário; reaplica para o botão não voltar ao azul com o campo vazio.
    // Escuta SOMENTE childList: observar `attributes` aqui fecharia o ciclo
    // observer -> escreve disabled -> novo record -> observer (tela travada).
    // O debounce curto junta as mutações em rajada numa única passada.
    var form = document.getElementById('mainform')
    if (form && window.MutationObserver) {
      var pending = false
      new MutationObserver(function () {
        if (pending) {
          return
        }
        pending = true
        window.setTimeout(function () {
          pending = false
          syncState(input, button)
        }, 50)
      }).observe(form, {
        childList: true,
        subtree: true
      })
    }
  }

  if ('loading' === document.readyState) {
    document.addEventListener('DOMContentLoaded', wire)
  } else {
    wire()
  }

  // O WooCommerce monta o formulário depois em algumas telas; tenta de novo.
  if (window.jQuery) {
    window.jQuery(function () {
      wire()
    })
  }
})()
