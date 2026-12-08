/**
 * Habilita o botão "Validar licença" do bloco PRO conforme o campo de licença.
 *
 * Cenário: versão PRO instalada, licença ainda vazia. O plugin gratuito libera o
 * campo de licença e mostra o botão de validação, mas ele nasce com `disabled` e
 * sem handler — o lojista vê o recurso e não consegue usar.
 *
 * Comportamento:
 *   - campo vazio (ou só espaços) -> botão cinza, sem clique;
 *   - campo com conteúdo         -> botão ativo;
 *   - clique                     -> POST em `redePRO/validateLicense` e feedback
 *                                   no próprio campo, sem recarregar a tela.
 *
 * O bloco só é ligado quando existe o campo real de licença; no modo sem PRO o
 * campo é `license_fake` e não há rota para validar.
 */
(function () {
  'use strict'

  var DISABLED_CLASS = 'lkn-validate-disabled'
  var WIRED_FLAG = 'lknValidateLicenseWired'

  var DEFAULT_MESSAGES = {
    validating: 'Validando...',
    success: 'Licença validada com sucesso!',
    error: 'Licença inválida ou expirada!',
    empty: 'Informe a licença.',
    offline: 'Não foi possível validar agora. Tente novamente.'
  }

  function getSection() {
    try {
      return new URLSearchParams(window.location.search).get('section')
    } catch (error) {
      return null
    }
  }

  function getConfig() {
    var config = null

    try {
      config = lknRedeValidateLicense
    } catch (error) {
      config = null
    }

    if (!config || 'object' !== typeof config) {
      return { root: '', nonce: '', messages: DEFAULT_MESSAGES }
    }

    var messages = DEFAULT_MESSAGES

    if (config.messages && 'object' === typeof config.messages) {
      messages = {
        validating: config.messages.validating || DEFAULT_MESSAGES.validating,
        success: config.messages.success || DEFAULT_MESSAGES.success,
        error: config.messages.error || DEFAULT_MESSAGES.error,
        empty: config.messages.empty || DEFAULT_MESSAGES.empty,
        offline: config.messages.offline || DEFAULT_MESSAGES.offline
      }
    }

    return {
      root: 'string' === typeof config.root ? config.root : '',
      nonce: 'string' === typeof config.nonce ? config.nonce : '',
      messages: messages
    }
  }

  function findNode(id) {
    if (!id || !document.getElementById) {
      return null
    }

    return document.getElementById(id)
  }

  function showFeedback(button, message, isError) {
    if (!button || !button.closest) {
      return
    }

    var fieldset = button.closest('td')

    if (!fieldset) {
      return
    }

    var existing = fieldset.querySelector('.lkn-validate-license-feedback')

    if (existing && existing.parentNode) {
      existing.parentNode.removeChild(existing)
    }

    var wrapper = document.createElement('span')
    wrapper.className = 'lkn-validate-license-feedback'
    wrapper.style.marginLeft = '8px'
    wrapper.style.color = isError ? '#d63638' : '#007017'
    wrapper.textContent = message
    fieldset.appendChild(wrapper)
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

  function validate(config, input, button) {
    var key = (input.value || '').trim()

    if ('' === key) {
      showFeedback(button, config.messages.empty, true)
      return
    }

    if ('' === config.root) {
      showFeedback(button, config.messages.offline, true)
      return
    }

    button.disabled = true
    button.classList.add('is-busy')
    showFeedback(button, config.messages.validating, false)

    var headers = { 'Content-Type': 'application/json' }

    if ('' !== config.nonce) {
      headers['X-WP-Nonce'] = config.nonce
    }

    var done = function (ok) {
      button.disabled = false
      button.classList.remove('is-busy')
      syncState(input, button)
      showFeedback(button, ok ? config.messages.success : config.messages.error, !ok)
    }

    try {
      window.fetch(config.root + 'redePRO/validateLicense', {
        method: 'POST',
        headers: headers,
        body: JSON.stringify({ license: key })
      }).then(function (response) {
        if (!response || !response.json) {
          done(false)
          return null
        }

        return response.json().then(function (result) {
          done(true === result)
          return null
        })
      }).catch(function () {
        done(false)
      })
    } catch (error) {
      done(false)
    }
  }

  function wire() {
    var section = getSection()

    if (!section) {
      return
    }

    var input = findNode('woocommerce_' + section + '_license')

    if (!input) {
      // Sem campo real de licença não há o que validar (modo sem PRO).
      return
    }

    // Só o botão inerte do bloco PRO falso. Quando a licença já está salva, o
    // plugin PRO renderiza o botão real e o JS dele (`...ValidateLicenseButton.js`)
    // já trata o clique; ligar aqui também dispararia duas requisições.
    var button = findNode('woocommerce_' + section + '_validate_license_fake')

    if (!button || button.getAttribute('data-lkn-wired') === 'true') {
      return
    }

    button.setAttribute('data-lkn-wired', 'true')

    var config = getConfig()

    if (button.hasAttribute && button.hasAttribute('for')) {
      button.removeAttribute('for')
    }

    syncState(input, button)

    input.addEventListener('input', function () {
      syncState(input, button)
    })
    input.addEventListener('change', function () {
      syncState(input, button)
    })

    button.addEventListener('click', function (event) {
      if (event && event.preventDefault) {
        event.preventDefault()
      }

      if (button.disabled) {
        return
      }

      validate(config, input, button)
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
