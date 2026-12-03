'use strict'
// Values that JSON cannot carry travel as handles (functions) or markers:
//   JS -> PHP   a function: {"$fn": id[, "props": {...}]}   (functions with own properties, like `plugin.withOptions()`
//               results, carry them as `props`); a PHP function that goes back: {"$php": id};
//               an `undefined` DEFAULT theme value: {"$u": 1}; other `undefined`/NaN/Infinity/BigInt/Symbol: null
//   PHP -> JS   a PHP callable: {"$fn": id[, "props"]} (we call it with the `call` op); a JS function coming back:
//               {"$js": id}; an `undefined` value: {"$u": 1}
// An empty PHP array arrives as `{}` (a JavaScript object); PHP lists arrive as arrays.
const { request } = require('./protocol.cjs')

const MAX_DEPTH = 256
const MAX_FUNCTIONS = 200000

const jsFns = new Map() // id -> function
const jsFnIds = new WeakMap() // function -> id
const phpFns = new Map() // php handle id -> proxy function
let nextFn = 1

function wellFormed(s) {
  return typeof s.isWellFormed === 'function' && !s.isWellFormed() ? s.toWellFormed() : s
}

function toPhp(v, path = []) {
  if (v === undefined || v === null) return null
  switch (typeof v) {
    case 'function': {
      if (v.__phpHandle !== undefined) return { $php: v.__phpHandle }
      let id = jsFnIds.get(v)
      if (id === undefined) {
        if (jsFns.size >= MAX_FUNCTIONS) throw new Error('too many functions passed to PHP')
        id = nextFn++
        jsFnIds.set(v, id)
        jsFns.set(id, v)
      }
      if (path.includes(v)) return { $fn: id }
      const keys = Object.keys(v)
      if (keys.length === 0) return { $fn: id }
      if (path.length > MAX_DEPTH) throw new Error('value is nested too deeply')
      const props = {}
      path.push(v)
      for (const k of keys) props[wellFormed(k)] = toPhp(v[k], path)
      path.pop()
      return { $fn: id, props }
    }
    case 'object': {
      if (path.includes(v)) return null // cycle
      if (path.length > MAX_DEPTH) throw new Error('value is nested too deeply')
      path.push(v)
      let out
      if (Array.isArray(v)) {
        out = v.map((x) => toPhp(x, path))
      } else {
        out = {}
        // an undefined DEFAULT travels as {$u:1}; other undefined properties as null (`'DEFAULT' in values` stays true)
        for (const k of Object.keys(v)) out[wellFormed(k)] = v[k] === undefined ? (k === 'DEFAULT' ? { $u: 1 } : null) : toPhp(v[k], path)
      }
      path.pop()
      return out
    }
    case 'number':
      return Number.isFinite(v) ? v : null
    case 'string':
      return wellFormed(v)
    case 'bigint':
    case 'symbol':
      return null
    default:
      return v
  }
}

function fromPhp(v) {
  if (v === null || typeof v !== 'object') return v
  if (Array.isArray(v)) return v.map((x) => fromPhp(x))
  const n = Object.keys(v).length
  if (v.$u !== undefined && n === 1) return undefined
  if (v.$js !== undefined && n === 1) return jsFns.get(v.$js)
  if (v.$fn !== undefined && (n === 1 || (n === 2 && v.props !== undefined))) return phpFunction(v.$fn, v.props)
  const out = {}
  for (const k of Object.keys(v)) if (k !== '__proto__') out[k] = fromPhp(v[k])
  return out
}

function phpFunction(id, props) {
  let f = phpFns.get(id)
  if (f === undefined) {
    f = function phpFunction(...args) {
      // a PHP `null` result is JavaScript `undefined` (api.theme()/config() resolve to undefined, not null)
      const r = request('call', [id, args.map((a) => toPhp(a))])
      return r === null || r === undefined ? undefined : fromPhp(r)
    }
    Object.defineProperty(f, '__phpHandle', { value: id, enumerable: false })
    phpFns.set(id, f)
  }
  if (props !== undefined) {
    for (const k of Object.keys(props)) {
      if (k === '__proto__') continue
      f[k] = fromPhp(props[k])
    }
  }
  return f
}

/** PHP calls JavaScript function `id`. */
function callJs(args) {
  const [id, fnArgs] = args
  const fn = jsFns.get(id)
  if (typeof fn !== 'function') throw new Error(`unknown JavaScript function handle ${id}`)
  const r = fn(...(Array.isArray(fnArgs) ? fnArgs : []).map((a) => fromPhp(a)))
  if (r !== null && typeof r === 'object' && typeof r.then === 'function') {
    throw new Error('A plugin or config callback returned a Promise: asynchronous callbacks are not supported by Tailwind CSS 4 either.')
  }
  return toPhp(r)
}

module.exports = { toPhp, fromPhp, callJs }
