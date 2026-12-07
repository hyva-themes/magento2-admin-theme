#!/usr/bin/env node
'use strict'
// Production side of the twphp JS bridge:  node server.cjs <path to tailwind.config.js|cjs|mjs>
//
// Loads the config the way Tailwind would (using the project's own `tailwindcss` install to resolve it), runs the
// plugins against the recording API of prepare.cjs and answers PHP's callbacks over stdin/stdout (JSON lines).
const path = require('path')
const readline = require('readline')
const { prepare, invoke } = require('./prepare.cjs')
const { loadConfig, resolveDeps, describeError } = require('./load.cjs')

// Plugins may print; stdout carries the protocol.
console.log = (...args) => console.error(...args)
console.info = (...args) => console.error(...args)

function send(msg) {
  process.stdout.write(JSON.stringify(msg) + '\n')
}

function fail(message) {
  send({ type: 'error', error: message })
  process.exit(1)
}

async function main() {
  const configPath = process.argv[2] ? path.resolve(process.argv[2]) : null
  if (!configPath) return fail('usage: server.cjs <config file>')
  process.chdir(path.dirname(configPath))
  let prepared
  try {
    const deps = resolveDeps(path.dirname(configPath))
    prepared = prepare(await loadConfig(configPath), deps)
  } catch (e) {
    return fail(describeError(e))
  }
  send({ type: 'ready', resolved: prepared.resolved, ops: prepared.ops })

  const rl = readline.createInterface({ input: process.stdin })
  rl.on('line', (line) => {
    let msg
    try {
      msg = JSON.parse(line)
    } catch (e) {
      return
    }
    if (msg.type !== 'rpc') return
    try {
      send({ type: 'rpcResult', id: msg.id, result: invoke(prepared.callbacks, msg.fn, msg.args) })
    } catch (e) {
      send({ type: 'rpcResult', id: msg.id, error: String((e && e.message) || e) })
    }
  })
  rl.on('close', () => process.exit(0))
}

main()
