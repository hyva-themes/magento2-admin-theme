#!/usr/bin/env node
'use strict'
// Exports a JavaScript Tailwind config to JSON the PHP engine can load without Node:
//   node export.cjs <tailwind.config.js>  >  twphp.config.json
// Plugin callbacks are evaluated for every configured value; arbitrary values and modifiers of plugin utilities
// are not part of the export (see "warnings" in the output).
const path = require('path')
const { prepare } = require('./prepare.cjs')
const { loadConfig, resolveDeps, describeError } = require('./load.cjs')

console.log = (...args) => console.error(...args)

async function main() {
  const file = process.argv[2] ? path.resolve(process.argv[2]) : null
  if (!file) {
    console.error('usage: export.cjs <config file>')
    process.exit(2)
  }
  process.chdir(path.dirname(file))
  const prepared = prepare(await loadConfig(file), resolveDeps(path.dirname(file)), { freeze: true })
  process.stdout.write(JSON.stringify({ twphp: 1, config: prepared.resolved, ops: prepared.ops, warnings: prepared.warnings }, null, 2) + '\n')
}

main().catch((e) => {
  console.error(describeError(e))
  process.exit(1)
})
