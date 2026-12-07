// Module customization hooks for `import()` (registered lazily by modules.cjs): when an ES module imports
// `tailwindcss/plugin` and the project has no usable `tailwindcss` package, hand out the bridge's own stand-in.
const SHIM = new URL('./shims/tailwindcss-plugin.cjs', import.meta.url).href

export async function resolve(specifier, context, nextResolve) {
  try {
    return await nextResolve(specifier, context)
  } catch (e) {
    if (specifier === 'tailwindcss/plugin' || specifier === 'tailwindcss/plugin.js') {
      return { url: SHIM, format: 'commonjs', shortCircuit: true }
    }
    throw e
  }
}
