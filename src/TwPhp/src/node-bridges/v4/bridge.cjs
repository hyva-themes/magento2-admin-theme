#!/usr/bin/env node
'use strict'
// twphp Tailwind CSS 4 bridge: the Node side of `Hyva\TwPhp\V4\Bridge\NodeBridge`.
//
//   node bridge.cjs            (spoken to over stdin/stdout, see protocol.cjs; started by PHP, never by hand)
//
// PHP operations:  resolve [id, base]        -> absolute real path of the module
//                  load    [path]            -> {path, base, module}  (functions as handles, see wire.cjs)
//                  call    [handle, args]    -> result of a JavaScript function handle
// SECURITY: loading a module executes its code with the privileges of this process, exactly as the Tailwind CLI does.
// PHP only sends ids taken from the trusted stylesheet/config, never anything derived from content files.
const path = require('path')

if (parseInt(process.versions.node, 10) < 20) {
  process.stderr.write('twphp bridge: Node.js >= 20 is required (found ' + process.versions.node + ')\n')
  process.exit(3)
}

const protocol = require('./protocol.cjs')
// stdout carries the protocol: whatever plugin code prints belongs on stderr
process.stdout.write = (chunk, encoding, callback) => process.stderr.write(chunk, encoding, callback)

const { send, readMessage, serve, errorMessage, handlers } = protocol
const { toPhp, callJs } = require('./wire.cjs')
const { resolveModule, loadModule } = require('./modules.cjs')

handlers.call = callJs

const PROTOCOL_VERSION = 1

async function dispatch(m) {
  const args = Array.isArray(m.args) ? m.args : []
  switch (m.op) {
    case 'resolve':
      return { path: resolveModule(String(args[0]), String(args[1])) }
    case 'load': {
      const file = String(args[0])
      const module = await loadModule(file)
      return { path: file, base: path.dirname(file), module: toPhp(module) }
    }
    case 'call':
      return callJs(args)
    default:
      throw new Error('unknown operation ' + String(m.op))
  }
}

async function main() {
  send({ t: 'hello', protocol: PROTOCOL_VERSION, node: process.versions.node })
  for (;;) {
    const m = readMessage()
    if (m.t !== 'req') continue
    if (m.op === 'shutdown') {
      send({ t: 'res', id: m.id, result: true })
      process.exit(0)
    }
    if (m.op === 'call') {
      serve(m, callJs)
      continue
    }
    try {
      send({ t: 'res', id: m.id, result: await dispatch(m) })
    } catch (e) {
      send({ t: 'res', id: m.id, error: errorMessage(e), name: e && e.name })
    }
  }
}

process.on('uncaughtException', (e) => {
  process.stderr.write('twphp bridge: ' + ((e && e.stack) || e) + '\n')
  process.exit(1)
})

main()
