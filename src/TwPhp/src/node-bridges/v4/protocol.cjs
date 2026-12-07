'use strict'
// Synchronous JSON-lines protocol over stdin/stdout, spoken in both directions.
//
//   request   {"t":"req","id":N,"op":"<name>","args":[...]}
//   response  {"t":"res","id":N,"result":...}   or   {"t":"res","id":N,"error":"message","name":"TypeError"}
//
// PHP asks Node to `resolve`/`load` modules and to `call` function handles; while running such a call, JavaScript may
// ask PHP to `call` a PHP handle (plugin API methods, `theme()`...). Requests therefore nest like a call stack: both
// sides, while waiting for a response, serve incoming requests first. Everything here is blocking on purpose: a plugin
// calls `api.theme(...)` and needs the answer right away.
//
// Never touch process.stdin (it would switch fd 0 to non-blocking); stdout is reserved for the protocol, anything a
// plugin prints goes to stderr.
const fs = require('fs')

const MAX_MESSAGE = 64 * 1024 * 1024
const MAX_DEPTH = 400
const EMPTY = Buffer.alloc(0)
const chunk = Buffer.allocUnsafe(1 << 16)
let rest = EMPTY
let parts = []
let partsLen = 0
let nextId = 1
let depth = 0

/** op name -> synchronous function(args) used to answer requests from PHP that arrive while we wait for a response */
const handlers = Object.create(null)

function sleep(ms) {
  Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, ms)
}

function die(message, code = 2) {
  try {
    fs.writeSync(2, 'twphp bridge: ' + message + '\n')
  } catch (e) {}
  process.exit(code)
}

function readLine() {
  for (;;) {
    if (rest.length > 0) {
      const nl = rest.indexOf(10)
      if (nl >= 0) {
        parts.push(rest.subarray(0, nl))
        const line = Buffer.concat(parts).toString('utf8')
        parts = []
        partsLen = 0
        rest = rest.subarray(nl + 1)
        return line
      }
      parts.push(rest)
      partsLen += rest.length
      rest = EMPTY
      if (partsLen > MAX_MESSAGE) die('message from PHP is too large')
    }
    let n
    try {
      n = fs.readSync(0, chunk, 0, chunk.length, null)
    } catch (e) {
      if (e.code === 'EAGAIN') {
        sleep(2)
        continue
      }
      if (e.code === 'EOF') n = 0
      else throw e
    }
    if (n === 0) process.exit(0) // PHP closed our stdin: done
    rest = Buffer.from(chunk.subarray(0, n))
  }
}

function writeAll(fd, buf) {
  let off = 0
  while (off < buf.length) {
    try {
      off += fs.writeSync(fd, buf, off, buf.length - off)
    } catch (e) {
      if (e.code === 'EAGAIN') {
        sleep(1)
        continue
      }
      if (e.code === 'EPIPE') process.exit(0)
      throw e
    }
  }
}

function send(msg) {
  const buf = Buffer.from(JSON.stringify(msg) + '\n', 'utf8')
  if (buf.length > MAX_MESSAGE) throw new Error('message to PHP is too large (' + buf.length + ' bytes)')
  writeAll(1, buf)
}

function readMessage() {
  for (;;) {
    const line = readLine()
    if (line === '') continue
    try {
      const m = JSON.parse(line)
      if (m !== null && typeof m === 'object') return m
    } catch (e) {}
    die('invalid message from PHP')
  }
}

function errorMessage(e) {
  const m = e && e.message !== undefined ? String(e.message) : String(e)
  return m.length > 65536 ? m.slice(0, 65536) + '…' : m
}

/** Answers one request from PHP with `fn(args)` (synchronous). */
function serve(m, fn) {
  let res
  try {
    if (++depth > MAX_DEPTH) throw new Error('callbacks are nested too deeply')
    const result = fn(m.args || [])
    if (result !== null && typeof result === 'object' && typeof result.then === 'function') {
      throw new Error('an asynchronous result (Promise) is not supported here')
    }
    res = { t: 'res', id: m.id, result }
  } catch (e) {
    res = { t: 'res', id: m.id, error: errorMessage(e), name: e && e.name }
  } finally {
    depth--
  }
  send(res)
}

class PhpError extends Error {}

/** Calls PHP and waits for the answer, serving nested requests meanwhile. */
function request(op, args) {
  const id = nextId++
  send({ t: 'req', id, op, args })
  for (;;) {
    const m = readMessage()
    if (m.t === 'res' && m.id === id) {
      if (m.error !== undefined) throw new PhpError(String(m.error))
      return m.result
    }
    if (m.t === 'req') {
      const h = handlers[m.op]
      serve(m, h ? h : () => { throw new Error('unknown operation ' + String(m.op)) })
    }
  }
}

module.exports = { handlers, request, serve, send, readMessage, errorMessage, die, PhpError }
