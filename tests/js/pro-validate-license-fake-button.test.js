'use strict'
/**
 * Teste (Node puro, sem WordPress) da sincronização do botão "Validar licença".
 *
 * Contexto: com o PRO ativo e a licença ainda vazia, o filtro do PRO não emitia
 * o botão de validação. O plugin gratuito então criava um `validate_license_fake`
 * inerte: o botão aparecia cinza, com o texto antigo e sem validar nada — a rota
 * só existe com o PRO carregado.
 *
 * Correção: o PRO passa a emitir sempre o botão real
 * (`woocommerce_{gateway}_validate_license`), nascendo `disabled`. Este script
 * sincroniza o estado com o campo: vazio => cinza e sem clique; digitou =>
 * habilitado. O clique e a requisição ficam com o JS do próprio PRO, então aqui
 * não se dispara requisição nenhuma (evita POST duplicado).
 *
 * Confere:
 *   1. campo vazio -> botão desabilitado e com a classe de cinza;
 *   2. digitar -> habilita;
 *   3. apagar (ou só espaços) -> volta a desabilitar;
 *   4. não escuta o botão `_fake`, que não tem rota;
 *   5. sem campo real de licença (free sem PRO) -> não faz nada.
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
      }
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
    hasAttribute: function (name) {
      return Object.prototype.hasOwnProperty.call(attributes, name)
    },
    removeAttribute: function (name) {
      delete attributes[name]
    }
  }

  return node
}

/**
 * @param {string} licenseValue valor inicial do campo de licença
 * @param {boolean} withPro     se o formulário tem o campo real (PRO presente)
 */
function buildHarness (licenseValue, withPro) {
  const input = makeElement('input')
  input.value = licenseValue

  const button = makeElement('input')
  button.disabled = true

  const fakeButton = makeElement('input')
  fakeButton.disabled = true

  const byId = {}

  if (withPro) {
    byId.woocommerce_rede_credit_license = input
    byId.woocommerce_rede_credit_validate_license = button
  } else {
    byId.woocommerce_rede_credit_license_fake = input
    byId.woocommerce_rede_credit_validate_license_fake = fakeButton
  }

  let fetchCalls = 0

  const win = {
    location: { search: '?page=wc-settings&tab=checkout&section=rede_credit' },
    fetch: function () {
      fetchCalls++
      return Promise.resolve({ json: function () { return Promise.resolve(true) } })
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

  vm.runInNewContext(fs.readFileSync(target, 'utf8'), sandbox)

  return {
    input: input,
    button: button,
    fakeButton: fakeButton,
    fetches: function () { return fetchCalls }
  }
}

console.log('=== Campo vazio: botão cinza e sem clique ===')
const empty = buildHarness('', true)
check('botão nasce desabilitado', true === empty.button.disabled)
check('aria-disabled marcado', 'true' === empty.button.getAttribute('aria-disabled'))
check('classe de cinza aplicada', empty.button.classList.contains('lkn-validate-disabled'))

console.log('\n=== Digitou: botão habilita ===')
const filled = buildHarness('', true)
filled.input.value = 'LICENCA-DO-CLIENTE-123'
filled.input.emit('input')
check('habilita ao digitar', false === filled.button.disabled)
check('aria-disabled removido', null === filled.button.getAttribute('aria-disabled'))
check('classe de cinza removida', false === filled.button.classList.contains('lkn-validate-disabled'))

console.log('\n=== Apagou o campo: volta a ficar cinza ===')
filled.input.value = '   '
filled.input.emit('input')
check('desabilita com só espaços', true === filled.button.disabled)
check('classe de cinza volta', filled.button.classList.contains('lkn-validate-disabled'))

filled.input.value = 'CHAVE'
filled.input.emit('change')
check('habilita também no change', false === filled.button.disabled)

console.log('\n=== Não dispara requisição própria ===')
check('nenhum fetch feito pelo script', 0 === filled.fetches())

console.log('\n=== Não mexe no botão fake (sem rota) ===')
const noPro = buildHarness('CHAVE', false)
noPro.input.value = 'OUTRA-CHAVE'
noPro.input.emit('input')
check('botão fake continua intocado', true === noPro.fakeButton.disabled)

console.log('\npassed: ' + passed + '   failed: ' + failed)
process.exit(failed > 0 ? 1 : 0)
