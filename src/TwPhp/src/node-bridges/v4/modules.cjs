'use strict'
// Module resolution and loading, using Node's own machinery: `createRequire(base).resolve()` first (the `node`/`require`
// conditions), then a small `exports` resolver for packages that only offer the `import` condition. Loading uses
// require() and falls back to import() for ES modules; TypeScript goes through the project's `jiti` when it has one.
const fs = require('fs')
const path = require('path')
const Module = require('module')
const { pathToFileURL } = require('url')

const EXTENSIONS = ['.js', '.cjs', '.mjs', '.ts', '.mts', '.cts', '.json']
const TS_EXTENSIONS = new Set(['.ts', '.mts', '.cts'])
const CONDITIONS = new Set(['node', 'import', 'require', 'module-sync', 'default'])

// `tailwindcss/plugin` for plugins in projects without a `tailwindcss` package (only for require(), not for `import`)
const SHIMS = {
  'tailwindcss/plugin': path.join(__dirname, 'shims', 'tailwindcss-plugin.cjs'),
  'tailwindcss/plugin.js': path.join(__dirname, 'shims', 'tailwindcss-plugin.cjs'),
}
const originalResolve = Module._resolveFilename
Module._resolveFilename = function (request, ...rest) {
  try {
    return originalResolve.call(this, request, ...rest)
  } catch (e) {
    if (Object.prototype.hasOwnProperty.call(SHIMS, request)) return SHIMS[request]
    throw e
  }
}

// In-thread synchronous hooks (Node >= 22.15) also cover require(esm) and import(); older Nodes get the asynchronous
// `register()` hooks for import() only (see importEsm).
let syncHooks = false
if (typeof Module.registerHooks === 'function') {
  try {
    Module.registerHooks({
      resolve(specifier, context, nextResolve) {
        try {
          return nextResolve(specifier, context)
        } catch (e) {
          if (Object.prototype.hasOwnProperty.call(SHIMS, specifier)) {
            return { url: pathToFileURL(SHIMS[specifier]).href, format: 'commonjs', shortCircuit: true }
          }
          throw e
        }
      },
    })
    syncHooks = true
  } catch (e) {}
}

function isFile(p) {
  try {
    return fs.statSync(p).isFile()
  } catch (e) {
    return false
  }
}

function isDir(p) {
  try {
    return fs.statSync(p).isDirectory()
  } catch (e) {
    return false
  }
}

function readJson(p) {
  try {
    return JSON.parse(fs.readFileSync(p, 'utf8'))
  } catch (e) {
    return null
  }
}

function notFound(id, base) {
  const e = new Error(`Could not resolve '${id}' from '${base}'`)
  e.code = 'MODULE_NOT_FOUND'
  return e
}

/** A file, a file plus an extension, or a directory (package.json "main", index.*) */
function resolveFile(p) {
  if (isFile(p)) return p
  for (const ext of EXTENSIONS) if (isFile(p + ext)) return p + ext
  if (isDir(p)) {
    const pkg = readJson(path.join(p, 'package.json'))
    if (pkg && typeof pkg.main === 'string') {
      const m = resolveFile(path.resolve(p, pkg.main))
      if (m) return m
    }
    for (const ext of EXTENSIONS) if (isFile(path.join(p, 'index' + ext))) return path.join(p, 'index' + ext)
  }
  return null
}

// --- package.json "exports" -----------------------------------------------------------------------------------------
function resolveTarget(target, match) {
  if (typeof target === 'string') return target.includes('*') ? target.split('*').join(match) : target
  if (Array.isArray(target)) {
    for (const t of target) {
      const r = resolveTarget(t, match)
      if (r !== undefined) return r
    }
    return undefined
  }
  if (target && typeof target === 'object') {
    for (const key of Object.keys(target)) {
      if (CONDITIONS.has(key)) {
        const r = resolveTarget(target[key], match)
        if (r !== undefined) return r
      }
    }
  }
  return undefined
}

function resolveExports(pkgDir, pkg, subpath) {
  let exp = pkg.exports
  if (typeof exp === 'string' || Array.isArray(exp) || (exp && typeof exp === 'object' && !Object.keys(exp).some((k) => k.startsWith('.')))) {
    exp = { '.': exp }
  }
  let target
  if (Object.prototype.hasOwnProperty.call(exp, subpath) && !subpath.includes('*')) {
    target = resolveTarget(exp[subpath], '')
  } else {
    let best = null
    for (const key of Object.keys(exp)) {
      const star = key.indexOf('*')
      if (star < 0) continue
      const prefix = key.slice(0, star)
      const suffix = key.slice(star + 1)
      if (subpath.startsWith(prefix) && subpath.length >= key.length && subpath.endsWith(suffix) && (best === null || prefix.length > best.prefix.length)) {
        best = { key, prefix, match: subpath.slice(prefix.length, subpath.length - suffix.length) }
      }
    }
    if (best) target = resolveTarget(exp[best.key], best.match)
  }
  if (typeof target !== 'string' || !target.startsWith('./')) {
    const e = new Error(`Package subpath '${subpath}' is not defined by "exports" in ${path.join(pkgDir, 'package.json')}`)
    e.code = 'ERR_PACKAGE_PATH_NOT_EXPORTED'
    throw e
  }
  const file = path.resolve(pkgDir, target)
  if (file !== pkgDir && !file.startsWith(pkgDir + path.sep)) throw new Error(`Invalid "exports" target '${target}' in ${pkgDir}`)
  return file
}

function resolveBareFallback(id, baseDir) {
  const m = /^((?:@[^/]+\/)?[^/]+)(\/.*)?$/.exec(id)
  if (!m) throw notFound(id, baseDir)
  const name = m[1]
  const subpath = m[2] ? '.' + m[2] : '.'
  for (let dir = baseDir; ; dir = path.dirname(dir)) {
    const pkgDir = path.join(dir, 'node_modules', name)
    if (isDir(pkgDir)) {
      const pkg = readJson(path.join(pkgDir, 'package.json')) || {}
      if (pkg.exports !== undefined && pkg.exports !== null) {
        const f = resolveFile(resolveExports(pkgDir, pkg, subpath))
        if (f) return f
      } else if (subpath === '.') {
        const f = resolveFile(pkgDir)
        if (f) return f
      } else {
        const f = resolveFile(path.join(pkgDir, subpath))
        if (f) return f
      }
    }
    if (path.dirname(dir) === dir) break
  }
  throw notFound(id, baseDir)
}

/** Resolves a `@plugin`/`@config` id to a real file path. */
function resolveModule(id, base) {
  if (typeof id !== 'string' || id === '' || id.includes('\0')) throw new Error('Invalid module id')
  const baseDir = path.resolve(base)
  let file
  if (id.startsWith('./') || id.startsWith('../') || id === '.' || id === '..' || path.isAbsolute(id)) {
    file = resolveFile(path.resolve(baseDir, id))
    if (!file) throw notFound(id, base)
  } else {
    try {
      file = Module.createRequire(path.join(baseDir, '_')).resolve(id)
    } catch (e) {
      if (e && (e.code === 'ERR_PACKAGE_PATH_NOT_EXPORTED' || e.code === 'MODULE_NOT_FOUND')) {
        try {
          file = resolveBareFallback(id, baseDir)
        } catch (e2) {
          if (Object.prototype.hasOwnProperty.call(SHIMS, id)) file = SHIMS[id]
          else throw e2.code === 'ERR_PACKAGE_PATH_NOT_EXPORTED' ? e2 : notFound(id, base)
        }
      } else {
        throw e
      }
    }
    if (!path.isAbsolute(file)) throw new Error(`'${id}' is a Node.js built-in module, not a plugin or config`)
  }
  return fs.realpathSync(file)
}

// --- loading --------------------------------------------------------------------------------------------------------
function isEsmError(e) {
  if (!e) return false
  if (e.code === 'ERR_REQUIRE_ESM' || e.code === 'ERR_REQUIRE_ASYNC_MODULE') return true
  return e instanceof SyntaxError && /Cannot use import statement|Unexpected token 'export'|import\.meta|Unexpected reserved word|await is only valid/.test(String(e.message))
}

async function loadTypeScript(file) {
  let jitiPath = null
  for (const from of [path.dirname(file), process.cwd()]) {
    try {
      jitiPath = Module.createRequire(path.join(from, '_')).resolve('jiti')
      break
    } catch (e) {}
  }
  if (jitiPath) {
    const jiti = require(jitiPath)
    if (typeof jiti.createJiti === 'function') {
      return await jiti.createJiti(pathToFileURL(file).href, { interopDefault: false }).import(file)
    }
    const factory = typeof jiti === 'function' ? jiti : jiti.default
    if (typeof factory === 'function') return factory(file, { interopDefault: false, esmResolve: true })(file)
  }
  try {
    return await import(pathToFileURL(file).href) // Node >= 22.18 strips types natively
  } catch (e) {
    throw new Error(`Cannot load the TypeScript file '${file}': install \`jiti\` in your project (npm install -D jiti) or use a JavaScript file. (${e && e.message})`)
  }
}

let hooksRegistered = false
function importEsm(file) {
  if (!hooksRegistered && !syncHooks) {
    hooksRegistered = true
    try {
      Module.register(pathToFileURL(path.join(__dirname, 'hooks.mjs')).href)
    } catch (e) {} // Node < 20.6: ES modules then need a resolvable `tailwindcss/plugin`
  }
  return import(pathToFileURL(file).href)
}

async function importModule(file) {
  const ext = path.extname(file).toLowerCase()
  if (TS_EXTENSIONS.has(ext)) return loadTypeScript(file)
  if (ext === '.mjs') return importEsm(file)
  if (ext === '.cjs' || ext === '.json') return require(file)
  if (packageType(file) === 'module') return importEsm(file)
  try {
    return require(file)
  } catch (e) {
    if (isEsmError(e)) return importEsm(file)
    throw e
  }
}

/** `type` of the nearest package.json ('module' | 'commonjs' | undefined) */
function packageType(file) {
  for (let dir = path.dirname(file); ; dir = path.dirname(dir)) {
    const pkg = path.join(dir, 'package.json')
    if (isFile(pkg)) {
      const j = readJson(pkg)
      return j && typeof j.type === 'string' ? j.type : undefined
    }
    if (path.dirname(dir) === dir) return undefined
  }
}

/** Loads the module at `file` and returns what Tailwind's own loader returns: `module.default ?? module`. */
async function loadModule(file) {
  const ns = await importModule(file)
  const m = ns !== null && (typeof ns === 'object' || typeof ns === 'function') && ns.default !== undefined ? ns.default : ns
  if (m === undefined || m === null || (typeof m !== 'object' && typeof m !== 'function')) {
    throw new Error(`'${file}' does not export a plugin function or a config object`)
  }
  return m
}

module.exports = { resolveModule, loadModule }
