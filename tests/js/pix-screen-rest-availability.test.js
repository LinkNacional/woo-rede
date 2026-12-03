'use strict'
/**
 * Teste (Node puro, sem WordPress) da tela de Pix do plugin gratuito.
 *
 * Contexto: o script usava `wpApiSettings.root` direto. `wpApiSettings` só é
 * localizado pelo core no handle `wp-api-request`; quando esse script não é
 * carregado na página (otimizador de JS, tema, ordem de enqueue), a linha
 * estoura `ReferenceError: wpApiSettings is not defined` dentro do
 * `$(window).on('load')`. O handler morre inteiro: o timer fica em 0s, o botão
 * "Já paguei o PIX" nunca habilita e não há verificação automática.
 *
 * Confere:
 *   1. sem `wpApiSettings` e com o fallback localizado pelo plugin, a
 *      verificação de status ainda chama a rota REST;
 *   2. sem nenhum dos dois, o script não derruba a tela e o botão de copiar
 *      continua ligado.
 *
 * Rodar:  node tests/js/pix-screen-rest-availability.test.js
 */

const fs = require('fs')
const path = require('path')
const vm = require('vm')

const target = path.join(__dirname, '..', '..', 'Public', 'js', 'pix', 'LknIntegrationRedeForWoocommercePix.js')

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

function buildHarness () {
  const loadHandlers = []
  const readyHandlers = []
  const ajaxCalls = []
  const clickHandlers = []
  const intervals = []

  function node (selector) {
    const self = {
      selector: selector,
      text () { return self },
      val () { return selector === '#donationId' ? '42' : '00020101021226' },
      prop () { return self },
      css () { return self },
      addClass () { return self },
      removeClass () { return self },
      remove () { return self },
      clone () { return node(selector) },
      insertAfter () { return self },
      on (event, fn) {
        if ('click' === event) {
          clickHandlers.push({ selector: selector, fn: fn })
        }
        return self
      }
    }
    return self
  }

  function $ (arg) {
    if (arg && arg.__isWindow) {
      return {
        on (event, fn) {
          if ('load' === event) {
            loadHandlers.push(fn)
          }
          return this
        }
      }
    }
    if (arg && arg.__isDocument) {
      return {
        ready (fn) {
          readyHandlers.push(fn)
          return this
        }
      }
    }
    if (typeof arg === 'function') {
      readyHandlers.push(arg)
      return node('function')
    }
    return node(arg)
  }

  $.ajax = function (options) {
    ajaxCalls.push(options)
    return Promise.resolve('')
  }

  const win = {
    __isWindow: true,
    setTimeout: function (fn) { return 0 },
    setInterval: function (fn) { intervals.push(fn); return intervals.length },
    clearInterval: function () {}
  }

  return {
    $,
    window: win,
    document: { __isDocument: true },
    loadHandlers,
    readyHandlers,
    ajaxCalls,
    clickHandlers,
    intervals
  }
}

function run (globals) {
  const h = buildHarness()

  const sandbox = {
    window: h.window,
    document: h.document,
    jQuery: h.$,
    navigator: {},
    alert: function () {},
    console: console,
    setTimeout: function (fn) { return 0 },
    setInterval: h.window.setInterval,
    clearInterval: h.window.clearInterval,
    Intl: Intl,
    Date: Date
  }

  Object.keys(globals || {}).forEach(function (key) {
    sandbox[key] = globals[key]
    if ('wpApiSettings' !== key) {
      h.window[key] = globals[key]
    }
  })

  vm.runInNewContext(fs.readFileSync(target, 'utf8'), sandbox)

  return h
}

function boot (h) {
  h.loadHandlers.forEach(function (fn) { fn() })
  h.readyHandlers.forEach(function (fn) { fn(h.$) })
  h.intervals.forEach(function (fn) {
    for (let i = 0; i < 70; i++) {
      fn()
    }
  })
}

const pixStrings = {
  copied: 'COPIADO',
  copy: 'COPIAR',
  shareError: 'Compartilhamento indisponível.',
  pixButton: 'Já paguei o PIX',
  successPayment: 'Pagamento concluído!',
  nextVerify: 'Próxima verificação em (N. tentativas',
  shareTitle: 'Pagamento via PIX'
}

console.log('=== Sem wpApiSettings: fallback localizado pelo plugin ===')
const withFallback = run({
  phpVarsPix: pixStrings,
  lknPixRest: { root: 'https://loja.test/wp-json/', nonce: 'abc' }
})
let fallbackError = null
try {
  boot(withFallback)
} catch (error) {
  fallbackError = error
}
check('não estoura exceção no load', null === fallbackError)
const fallbackCall = withFallback.ajaxCalls.filter(function (call) {
  return -1 !== String(call.url).indexOf('verifyPixRedeStatus')
})[0]
check('chama a rota REST de verificação de status', !!fallbackCall)
check(
  'usa a raiz REST do fallback',
  !!fallbackCall && 0 === String(fallbackCall.url).indexOf('https://loja.test/wp-json/')
)

console.log('\n=== Sem wpApiSettings e sem fallback: tela não pode morrer ===')
const noRest = run({ phpVarsPix: pixStrings })
let noRestError = null
try {
  boot(noRest)
} catch (error) {
  noRestError = error
}
check('não estoura exceção no load', null === noRestError)
const copyHandler = noRest.clickHandlers.filter(function (entry) {
  return '.button_copy_code' === entry.selector
})[0]
check('botão de copiar continua ligado', !!copyHandler)

console.log('\n----------------------------------------')
console.log('Passou: ' + passed + '  |  Falhou: ' + failed)

process.exit(failed === 0 ? 0 : 1)
