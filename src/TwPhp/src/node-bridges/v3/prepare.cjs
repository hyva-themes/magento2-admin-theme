'use strict'
// Node side of the twphp JS bridge.
//
// `prepare(config, deps)` resolves a (JavaScript) Tailwind config the way Tailwind does, runs its plugins against a
// recording copy of the plugin API and returns everything the PHP engine needs as plain JSON, plus a table of the
// callbacks (matchUtilities / matchVariant functions, content extractors…) PHP invokes on demand.
//
//   deps = { resolveConfig, postcss, selectorParser }   (all three come from the project's own tailwindcss install)

function isObject(v) {
  return typeof v === 'object' && v !== null && !Array.isArray(v)
}

function toPath(path) {
  if (Array.isArray(path)) return path
  let open = path.split('[').length - 1
  let close = path.split(']').length - 1
  if (open !== close) throw new Error(`Path is invalid. Has unbalanced brackets: ${path}`)
  return path.split(/\.(?![^\[]*\])|[\[\]]/g).filter(Boolean)
}

function dlv(obj, key, def) {
  let parts = Array.isArray(key) ? key : String(key).split('.')
  for (let p of parts) {
    if (obj === undefined || obj === null) return def
    obj = obj[p]
  }
  return obj === undefined ? def : obj
}

function escapeClassName(className, selectorParser) {
  let node = selectorParser.className()
  node.value = className
  let v = node.raws && node.raws.value !== undefined ? node.raws.value : node.value
  return v.replace(/\\,/g, '\\2c ')
}

function transformThemeValue(section) {
  if (['fontSize', 'outline'].includes(section)) {
    return (value) => {
      if (typeof value === 'function') value = value({})
      if (Array.isArray(value)) value = value[0]
      return value
    }
  }
  if (section === 'fontFamily') {
    return (value) => {
      if (typeof value === 'function') value = value({})
      let families = Array.isArray(value) && isObject(value[1]) ? value[0] : value
      return Array.isArray(families) ? families.join(', ') : families
    }
  }
  if (
    [
      'boxShadow',
      'transitionProperty',
      'transitionDuration',
      'transitionDelay',
      'transitionTimingFunction',
      'backgroundImage',
      'backgroundSize',
      'backgroundColor',
      'cursor',
      'animation',
    ].includes(section)
  ) {
    return (value) => {
      if (typeof value === 'function') value = value({})
      if (Array.isArray(value)) value = value.join(', ')
      return value
    }
  }
  if (['gridTemplateColumns', 'gridTemplateRows', 'objectPosition'].includes(section)) {
    return (value, deps) => {
      if (typeof value === 'function') value = value({})
      if (typeof value === 'string') value = deps.postcss.list.comma(value).join(' ')
      return value
    }
  }
  return (value, opts = {}) => (typeof value === 'function' ? value(opts) : value)
}

function isValidVariantFormatString(format) {
  return format.startsWith('@') || format.includes('&')
}

/** Makes a value JSON friendly (RegExp => {__regex}, raw PostCSS nodes => {__css}, functions are dropped or registered). */
function jsonSafe(value, register) {
  return JSON.parse(
    JSON.stringify(value, function (key, v) {
      let raw = this[key]
      if (typeof raw === 'function') return register ? { __fn: register(raw) } : undefined
      if (raw instanceof RegExp) return { __regex: raw.source, __flags: raw.flags }
      // raw PostCSS nodes are sent as CSS text
      if (raw && typeof raw === 'object' && ['rule', 'atrule', 'decl', 'root', 'comment'].includes(raw.type) && typeof raw.toString === 'function') {
        return { __css: raw.type === 'decl' ? `${raw.prop}: ${raw.value}${raw.important ? ' !important' : ''}` : raw.toString() }
      }
      return v
    }) ?? 'null'
  )
}

/** Inverse of the `__undef` marker for callback arguments. */
function revive(value) {
  if (Array.isArray(value)) return value.map(revive)
  if (value && typeof value === 'object') {
    if (value.__undef === 1 && Object.keys(value).length === 1) return undefined
    return Object.fromEntries(Object.entries(value).map(([k, v]) => [k, revive(v)]))
  }
  return value
}

function formatClass(prefix, key) {
  if (key === 'DEFAULT') return prefix
  if (key === '-' || key === '-DEFAULT') return `-${prefix}`
  if (key.startsWith('-')) return `-${prefix}${key}`
  if (key.startsWith('/')) return `${prefix}${key}`
  return `${prefix}-${key}`
}

function negate(value) {
  value = `${value}`
  if (value === '0') return '0'
  if (/^[+-]?(\d+|\d*\.\d+)(e[+-]?\d+)?(%|\w+)?$/.test(value)) return value.replace(/^[+-]?/, (sign) => (sign === '-' ? '' : '-'))
  for (const fn of ['var', 'calc', 'min', 'max', 'clamp']) if (value.includes(`${fn}(`)) return `calc(${value} * -1)`
  return undefined
}

/**
 * @param {object} options { freeze } `freeze` evaluates callbacks for every configured value instead of keeping them: the
 *        result needs no Node at build time, but arbitrary values and modifiers of those utilities/variants are lost.
 */
function prepare(config, deps, options = {}) {
  const freeze = !!options.freeze
  const warnings = []
  const { postcss, selectorParser } = deps
  const resolved = deps.resolveConfig(config)
  const callbacks = []
  const register = (fn) => callbacks.push(fn) - 1
  const ops = []

  const prefixOf = () => resolved.prefix || ''
  const e = (name) => escapeClassName(name, selectorParser)

  function theme(path, defaultValue, opts = {}) {
    let parts = toPath(path)
    let value = dlv(resolved, ['theme', ...parts], defaultValue)
    return transformThemeValue(parts[0])(value, Object.assign({ postcss }, opts))
  }

  // One entry per variant *function* (each gets its own bit); an entry that is a list holds the parallel
  // alternatives a single function returned. `mutates[i]` is a callback id when function i changes the rule itself
  // (declarations, nodes) rather than only its selector: PHP then asks Node to apply it to every rule.
  function variantFormats(name, definition) {
    let list = [].concat(definition)
    let out = []
    let mutates = []
    for (let item of list) {
      if (typeof item === 'string') {
        if (!isValidVariantFormatString(item)) {
          throw new Error(
            `Your custom variant \`${name}\` has an invalid format string. Make sure it's an at-rule or contains a \`&\` placeholder.`
          )
        }
        out.push(item)
        mutates.push(null)
        continue
      }
      let { alts, mutates: mutated } = evaluateVariantFunction(name, item)
      if (alts.length === 1) out.push(alts[0])
      else if (alts.length > 1) out.push(alts)
      else continue
      if (mutated && freeze) warnings.push(`variant ${name}: modifies the rule itself; only its selector part is exported`)
      mutates.push(mutated && !freeze ? register(makeMutator(name, item)) : null)
    }
    return { formats: out, mutates }
  }

  const placeholder = '__twphp_candidate__'

  function makeApi(clone, name, state) {
    const separator = resolved.separator || ':'
    const modifySelectors = (modifierFunction) => {
      state.backup = true
      clone.walkRules((rule) => {
        rule.raws.originalSelector = rule.raws.originalSelector ?? rule.selector
        rule.selectors = rule.selectors.map((selector) =>
          modifierFunction({
            get className() {
              let cls
              selectorParser((s) => s.walkClasses((c) => (cls = cls ?? c.value))).processSync(selector)
              return cls
            },
            selector,
          })
        )
      })
      return clone
    }
    const container = (() => {
      state.backup = true
      clone.walkRules((rule) => (rule.raws.originalSelector = rule.raws.originalSelector ?? rule.selector))
      return clone
    })()
    return {
      modifySelectors,
      container,
      separator,
      wrap(wrapper) {
        let nodes = clone.nodes
        clone.removeAll()
        wrapper.append(nodes)
        clone.append(wrapper)
        state.wraps.push(`@${wrapper.name} ${wrapper.params}`.trim())
      },
      format(f) {
        state.selFormats.push(f)
      },
      args: { modifier: null, value: undefined },
    }
  }

  // Restores the selectors a variant function rewrote and turns the rewrite into a format string.
  function derivedFormats(clone, name, state) {
    const separator = resolved.separator || ':'
    clone.walkRules((rule) => {
      let before = rule.raws.originalSelector
      if (!before) return
      delete rule.raws.originalSelector
      if (before === rule.selector) return
      let modified = rule.selector
      let rebuilt = selectorParser((selectors) => {
        selectors.walkClasses((c) => {
          c.value = `${name}${separator}${c.value}`
        })
      }).processSync(before)
      state.selFormats.push(modified.replace(rebuilt, '&'))
      rule.selector = before
    })
  }

  // Runs a variant function once on a probe rule and returns its alternatives (format strings) plus whether it
  // changed more than the selector.
  function evaluateVariantFunction(name, fn) {
    const probeCss = `.${placeholder} { --twphp-probe: 1; }`
    const clone = postcss.parse(probeCss)
    const state = { backup: false, selFormats: [], wraps: [] }
    const api = makeApi(clone, name, state)
    let result = fn(api)

    if (Array.isArray(result)) {
      // parallel alternatives; whatever else the function did to the container is ignored (like Tailwind)
      return { alts: result.filter((r) => typeof r === 'string'), mutates: false }
    }
    if (typeof result === 'string') {
      if (!isValidVariantFormatString(result)) {
        throw new Error(
          `Your custom variant \`${name}\` has an invalid format string. Make sure it's an at-rule or contains a \`&\` placeholder.`
        )
      }
      if (!state.selFormats.length && !state.wraps.length && !state.backup) return { alts: [result], mutates: false }
      if (result.startsWith('@')) state.wraps.push(result)
      else state.selFormats.push(result)
    }
    if (state.backup) derivedFormats(clone, name, state)
    let mutates = clone.toString() !== postcss.parse(probeCss).toString() && state.wraps.length === 0
    // formats compose: every later one wraps the earlier ones (its `&` stands for what came before)
    let composed = state.selFormats.reduce((acc, f) => (acc === null ? f : f.replace(/&/g, acc)), null)
    let out = composed
    for (let w of state.wraps) out = out === null ? w : `${w}{${out}}`
    return { alts: out === null ? [] : [out], mutates }
  }

  // Applies a rule-mutating variant function to real CSS (selectors are placeholders): css in, css out.
  function makeMutator(name, fn) {
    return (css) => {
      const clone = postcss.parse(css)
      const state = { backup: false, selFormats: [], wraps: [] }
      let result = fn(makeApi(clone, name, state))
      if (!Array.isArray(result) && state.backup) derivedFormats(clone, name, { selFormats: [] })
      return clone.toString()
    }
  }

  function normalizeTypes(options) {
    return options
  }

  const api = {
    postcss,
    prefix: (selector) => {
      if (!prefixOf()) return selector
      let ast = selectorParser().astSync(selector)
      ast.walkClasses((c) => {
        c.value = `${prefixOf()}${c.value}`
      })
      return ast.toString()
    },
    e,
    config: (path, def) => (path ? dlv(resolved, path, def) : resolved),
    theme,
    corePlugins: (path) => {
      if (Array.isArray(resolved.corePlugins)) return resolved.corePlugins.includes(path)
      return dlv(resolved, ['corePlugins', path], true)
    },
    variants: () => [],
    addBase(css) {
      ops.push({ op: 'base', css: jsonSafe(css) })
    },
    addDefaults(group, declarations) {
      ops.push({ op: 'defaults', group, declarations: jsonSafe(declarations) })
    },
    addComponents(css, options) {
      ops.push({ op: 'components', css: jsonSafe(css), options: jsonSafe(Array.isArray(options) ? {} : options || {}) })
    },
    addUtilities(css, options) {
      ops.push({ op: 'utilities', css: jsonSafe(css), options: jsonSafe(Array.isArray(options) ? {} : options || {}) })
    },
    matchUtilities(utilities, options) {
      if (freeze) return freezeMatch('utilities', utilities, options || {})
      let fns = {}
      for (let key in utilities) fns[key] = register(utilities[key])
      ops.push({ op: 'matchUtilities', fns, options: jsonSafe(normalizeTypes(options || {})) })
    },
    matchComponents(components, options) {
      if (freeze) return freezeMatch('components', components, options || {})
      let fns = {}
      for (let key in components) fns[key] = register(components[key])
      ops.push({ op: 'matchComponents', fns, options: jsonSafe(normalizeTypes(options || {})) })
    },
    addVariant(name, definition, options = {}) {
      let { formats, mutates } = variantFormats(name, definition)
      ops.push({ op: 'variant', name, formats, mutates, options: jsonSafe(options) })
    },
    matchVariant(name, fn, options = {}) {
      if (freeze) return freezeVariant(name, fn, options)
      let sort = typeof options.sort === 'function' ? register(options.sort) : null
      ops.push({
        op: 'matchVariant',
        name,
        fn: register(fn),
        options: jsonSafe(
          Object.assign({}, options, {
            sort: undefined,
            // `undefined` values are meaningful (a DEFAULT of undefined) and would vanish in JSON
            values: options.values
              ? Object.fromEntries(Object.entries(options.values).map(([k, v]) => [k, v === undefined ? { __undef: 1 } : v]))
              : undefined,
          })
        ),
        sort,
      })
    },
  }

  // `darkMode: ['variant', fn]`: evaluate the function now, PHP registers the `dark` variant itself
  if (Array.isArray(resolved.darkMode) && typeof resolved.darkMode[1] === 'function') {
    let { alts } = evaluateVariantFunction('dark', resolved.darkMode[1])
    resolved.darkMode = [resolved.darkMode[0], alts.length > 1 ? [alts] : alts]
  }

  // freeze mode: evaluate matchUtilities / matchVariant callbacks for every configured value
  function freezeMatch(kind, map, options) {
    let values = options.values || {}
    let css = []
    for (let [prefix, fn] of Object.entries(map)) {
      for (let [key, value] of Object.entries(values)) {
        if (value === undefined || value === null || (options.filterDefault && key === 'DEFAULT')) continue
        let attempts = [[key, value]]
        if (options.supportsNegativeValues) {
          let negative = negate(value)
          if (negative !== undefined) attempts.push([`-${key}`, negative])
        }
        for (let [k, v] of attempts) {
          let result
          try {
            result = fn(v, { get modifier() { return undefined } })
          } catch (e) {
            warnings.push(`${prefix}-${k}: ${e.message}`)
            continue
          }
          for (let decl of [].concat(result).filter(Boolean)) css.push({ [`.${e(formatClass(prefix, k))}`]: decl })
        }
      }
    }
    ops.push({ op: kind, css: jsonSafe(css), options: jsonSafe({ respectPrefix: options.respectPrefix, respectImportant: options.respectImportant }) })
    warnings.push(`${Object.keys(map).join(', ')}: only the configured values are exported (arbitrary values and modifiers need the Node bridge)`)
  }

  function freezeVariant(name, fn, options) {
    let values = options.values || {}
    for (let [key, value] of Object.entries(values)) {
      if (value === undefined && key !== 'DEFAULT') continue
      let formats
      try {
        formats = fn(value, { modifier: undefined })
      } catch (err) {
        warnings.push(`variant ${name}-${key}: ${err.message}`)
        continue
      }
      formats = [].concat(formats).filter((f) => typeof f === 'string' && f.trim() !== '')
      if (formats.length === 0) continue
      let variantName = key === 'DEFAULT' ? name : name === '@' ? `@${key}` : `${name}-${key}`
      ops.push({ op: 'variant', name: variantName, formats: formats.length > 1 ? [formats] : formats, mutates: [], options: {} })
    }
    warnings.push(`variant ${name}: only the configured values are exported (arbitrary values need the Node bridge)`)
  }

  for (let plugin of resolved.plugins || []) {
    if (plugin && plugin.__isOptionsFunction) plugin = plugin()
    let handler = typeof plugin === 'function' ? plugin : plugin && plugin.handler
    if (typeof handler === 'function') handler(api)
  }

  // content extractors / transformers are callbacks as well
  let content = Object.assign({}, resolved.content)
  for (let key of ['extract', 'transform']) {
    let map = {}
    for (let [ext, fn] of Object.entries(content[key] || {})) {
      if (typeof fn === 'function') map[ext] = { __fn: register(fn) }
    }
    content[key] = map
  }
  let out = Object.assign({}, resolved, { content, plugins: undefined, presets: undefined })
  // functions left inside the theme (e.g. colours defined as `({ opacityValue }) => …`) are called back on demand
  if (freeze) {
    // colours defined as functions keep an opacity placeholder; other callbacks (extractors) cannot be exported
    let resolveFn = (f) => {
      try {
        return f({ opacityValue: '<alpha-value>', opacityVariable: '--tw-opacity' })
      } catch (err) {
        warnings.push(`theme function: ${err.message}`)
        return undefined
      }
    }
    out = JSON.parse(JSON.stringify(out, function (k, v) {
      let raw = this[k]
      if (typeof raw === 'function') return k === 'extract' || k === 'transform' ? undefined : resolveFn(raw)
      return v
    }))
    out.content = Object.assign({}, out.content, { extract: {}, transform: {} })
    return { resolved: jsonSafe(out), ops, callbacks: [], warnings }
  }
  return { resolved: jsonSafe(out, register), ops, callbacks, warnings }
}

/** Calls callback `id` with JSON arguments; returns a JSON-able result. */
function invoke(callbacks, id, args) {
  let fn = callbacks[id]
  if (typeof fn !== 'function') throw new Error(`unknown callback ${id}`)
  let result = fn(...revive(args))
  return result === undefined ? null : jsonSafe(result)
}

module.exports = { prepare, invoke, jsonSafe }
