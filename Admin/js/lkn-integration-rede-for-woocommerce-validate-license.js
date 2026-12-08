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

  function syncState(input, button) {
    var value = input.value || ''
    var empty = '' === value.replace(/\s+/g, '')

    if (empty) {
      button.disabled = true
      button.setAttribute('aria-disabled', 'true')
      button.classList.add(DISABLED_CLASS)
      return
    }

    button.disabled = false
    button.removeAttribute('aria-disabled')
    button.classList.remove(DISABLED_CLASS)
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
