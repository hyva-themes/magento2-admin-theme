'use strict'
// Stand-in for `tailwindcss/plugin`, used only when the project has no `tailwindcss` package to resolve it from
// (a PHP project that never ran `npm install tailwindcss`). Same shape as tailwindcss/src/plugin.ts.
function createPlugin(handler, config) {
  return { handler, config }
}

createPlugin.withOptions = function (pluginFunction, configFunction = () => ({})) {
  function optionsFunction(options) {
    return { __options: options, handler: pluginFunction(options), config: configFunction(options) }
  }
  optionsFunction.__isOptionsFunction = true
  optionsFunction.__pluginFunction = pluginFunction
  optionsFunction.__configFunction = configFunction
  return optionsFunction
}

module.exports = createPlugin
module.exports.default = createPlugin
