'use strict'
// Loading a Tailwind config file (CommonJS, ESM) and finding the project's own tailwindcss install.
const path = require('path')
const { pathToFileURL } = require('url')

/**
 * Creates an error the user can act on: the bridge reports its message without a stack trace.
 * @param {string} message
 * @returns {Error}
 */
function userError(message) {
  const e = new Error(message)
  e.twphpUser = true
  return e
}

/**
 * Turns a "module not found" error for a package the config loads into a user error that names the package.
 * @param {*} e the error thrown while loading the config
 * @param {string} file absolute path of the config
 * @returns {*} the user error, or `e` itself for any other error
 */
function missingModule(e, file) {
  if (!e || (e.code !== 'MODULE_NOT_FOUND' && e.code !== 'ERR_MODULE_NOT_FOUND')) return e
  const m = /Cannot find (?:module|package) '([^'./][^']*)'/.exec(String(e.message))
  if (!m) return e
  return userError(`Cannot find the "${m[1]}" package that ${path.basename(file)} (or a module it loads) requires. Run "npm install" in the theme, or export the config to JSON/PHP.`)
}

async function loadConfig(file) {
  if (/\.(ts|mts|cts)$/.test(file)) {
    throw userError('TypeScript configs are not supported; compile it to JavaScript or export it to JSON/PHP.')
  }
  let mod
  try {
    if (/\.mjs$/.test(file)) {
      mod = await import(pathToFileURL(file).href)
    } else {
      try {
        mod = require(file)
      } catch (e) {
        if (e && e.code === 'ERR_REQUIRE_ESM') mod = await import(pathToFileURL(file).href)
        else throw e
      }
    }
  } catch (e) {
    throw missingModule(e, file)
  }
  if (mod && mod.__esModule) return mod.default
  if (mod && mod.default !== undefined && Object.keys(mod).length === 1) return mod.default
  return mod
}

function resolveDeps(dir) {
  const find = (id, from) => require.resolve(id, { paths: from })
  let twPkg
  try {
    twPkg = find('tailwindcss/package.json', [dir])
  } catch (e) {
    throw userError(`Cannot find the "tailwindcss" package from ${dir}. Run "npm install" in the theme (the JavaScript config needs it), or export the config to JSON/PHP.`)
  }
  const twDir = path.dirname(twPkg)
  const version = String(require(twPkg).version || '')
  if (parseInt(version, 10) >= 4) {
    throw userError(`The "tailwindcss" package in ${twDir} is version ${version}; a Tailwind 3 JavaScript config needs tailwindcss 3. Install it ("npm install tailwindcss@3") or export the config to JSON/PHP.`)
  }
  const from = [twDir, dir]
  const resolveConfig = require(find('tailwindcss/resolveConfig', [dir]))
  return {
    resolveConfig: resolveConfig.default || resolveConfig,
    postcss: require(find('postcss', from)),
    selectorParser: require(find('postcss-selector-parser', from)),
  }
}

/**
 * The text of an error for the PHP side: the message of a user error, the stack of anything else.
 * @param {*} e
 * @returns {string}
 */
function describeError(e) {
  return String((e && (e.twphpUser ? e.message : e.stack)) || e)
}

module.exports = { loadConfig, resolveDeps, describeError }
