'use strict'
/**
 * Teste (Node puro, sem WordPress) do botão "Validar licença" do bloco PRO do
 * plugin gratuito.
 *
 * Cenário: versão PRO instalada, licença ainda vazia. O plugin gratuito libera
 * o campo de licença e exibe o botão de validação, mas ele nasce inerte:
 * `disabled` e sem handler. O lojista vê o recurso e não consegue usar.
 *
 * Confere:
 *   1. campo vazio -> botão desabilitado e clique não dispara requisição;
 *   2. digitar -> botão habilita;
 *   3. clicar com licença -> POST em `redePRO/validateLicense` com a chave;
 *   4. apagar o campo -> botão volta a ficar desabilitado.
 *
 * Rodar: node tests/js/pro-validate-license-fake-button.test.js
 */

const fs = require('fs')
const path = require('path')
const vm = require('vm')

const target = path.join(
  __dirname,
  '..',
  '..',
  'Admin',
  'js',
  'lkn-integration-rede-for-woocommerce-validate-license.js'
)

let passed = 0
let failed = 0

function check (label, condition) {
  if (condition) {
    passed++
    console.log('  [ok]    ' + label)
    return
  }
  failed++
  console.log('  [FALHA] ' + label)
}

function makeElement (tagName) {
  const listeners = {}
  const classes = []
  const attributes = {}

  const node = {
    tagName: tagName,
    value: '',
    disabled: false,
    style: {},
    textContent: '',
    classList: {
      add: function (name) {
        if (-1 === classes.indexOf(name)) {
          classes.push(name)
        }
      },
      remove: function (name) {
        const index = classes.indexOf(name)
        if (-1 !== index) {
          classes.splice(index, 1)
        }
      },
      contains: function (name) {
        return -1 !== classes.indexOf(name)
      },
      _list: classes
    },
    addEventListener: function (event, handler) {
      listeners[event] = listeners[event] || []
      listeners[event].push(handler)
    },
    emit: function (event) {
      const handlers = listeners[event] || []
      handlers.forEach(function (handler) {
        handler({ target: node, preventDefault: function () {}, stopPropagation: function () {} })
      })
    },
    setAttribute: function (name, value) {
      attributes[name] = String(value)
    },
    getAttribute: function (name) {
      return Object.prototype.hasOwnProperty.call(attributes, name) ? attributes[name] : null
    },
    removeAttribute: function (name) {
      delete attributes[name]
    },
    closest: function () {
      return fieldset
    },
    appendChild: function () {},
    querySelector: function () {
      return null
    },
    _attributes: attributes,
    _listeners: listeners
  }

  return node
}

const fieldset = makeElement('td')
fieldset.appendChild = function () {}
fieldset.querySelector = function () { return null }

function buildHarness (licenseValue, restConfig) {
  const input = makeElement('input')
  input.value = licenseValue

  const button = makeElement('input')
  button.disabled = true
  button.setAttribute('aria-disabled', 'true')

  const calls = []
  const byId = {
    woocommerce_rede_credit_license: input,
    woocommerce_rede_credit_validate_license_fake: button
  }

  const win = {
    location: { search: '?page=wc-settings&tab=checkout&section=rede_credit' },
    fetch: function (url, options) {
      calls.push({ url: url, options: options })
      return Promise.resolve({ ok: true, json: function () { return Promise.resolve(false) } })
    }
  }

  const sandbox = {
    window: win,
    document: {
      readyState: 'complete',
      getElementById: function (id) { return byId[id] || null },
      createElement: function (tagName) { return makeElement(tagName) },
      addEventListener: function () {}
    },
    console: console,
    URLSearchParams: URLSearchParams,
    JSON: JSON
  }

  sandbox.lknRedeValidateLicense = restConfig

  vm.runInNewContext(fs.readFileSync(target, 'utf8'), sandbox)

  return { input: input, button: button, calls: calls }
}

console.log('=== Campo vazio: botão cinza e sem clique ===')
const empty = buildHarness('', { root: 'https://loja.test/wp-json/', nonce: 'abc', messages: {} })
check('botão nasce desabilitado', true === empty.button.disabled)
check('botão marcado como aria-disabled', 'true' === empty.button.getAttribute('aria-disabled'))
check('classe de cinza aplicada', empty.button.classList.contains('lkn-validate-disabled'))
empty.button.emit('click')
check('clique com campo vazio não chama a API', 0 === empty.calls.length)

console.log('\n=== Digitou: botão habilita ===')
const filled = buildHarness('', { root: 'https://loja.test/wp-json/', nonce: 'abc', messages: {} })
filled.input.value = 'LICENCA-DO-CLIENTE-123'
filled.input.emit('input')
check('botão habilita ao digitar', false === filled.button.disabled)
check('aria-disabled removido', null === filled.button.getAttribute('aria-disabled'))

console.log('\n=== Clique com licença: valida na hora ===')
filled.button.emit('click')
check('dispara uma requisição', 1 === filled.calls.length)
const call = filled.calls[0] || { url: '', options: {} }
check('rota correta', -1 !== String(call.url).indexOf('redePRO/validateLicense'))
check('usa a raiz REST localizada', 0 === String(call.url).indexOf('https://loja.test/wp-json/'))
check('método POST', 'POST' === String(call.options.method).toUpperCase())
const body = String(call.options.body || '')
check('envia a licença digitada', -1 !== body.indexOf('LICENCA-DO-CLIENTE-123'))
check('envia nonce REST', 'abc' === (call.options.headers && call.options.headers['X-WP-Nonce']))

console.log('\n=== Apagou o campo: volta a ficar cinza ===')
const cleared = buildHarness('', { root: 'https://loja.test/wp-json/', nonce: 'abc', messages: {} })
cleared.input.value = 'CHAVE'
cleared.input.emit('input')
check('habilita com conteúdo', false === cleared.button.disabled)
cleared.input.value = '   '
cleared.input.emit('input')
check('desabilita com só espaços', true === cleared.button.disabled)
check('classe de cinza volta', cleared.button.classList.contains('lkn-validate-disabled'))

console.log('\n=== Sem raiz REST: não quebra a tela ===')
const noRest = buildHarness('CHAVE', null)
let noRestError = null
try {
  noRest.button.emit('click')
} catch (error) {
  noRestError = error
}
check('não estoura exceção', null === noRestError)

console.log('\npassed: ' + passed + '   failed: ' + failed)
process.exit(failed > 0 ? 1 : 0)
