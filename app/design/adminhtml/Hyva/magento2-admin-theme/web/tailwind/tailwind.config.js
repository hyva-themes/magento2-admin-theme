/** @type {import('tailwindcss').Config} */
module.exports = {
  content: [
    "../../**/*.phtml",
    "../../**/*.xml",
  ],
  theme: {
    extend: {},
  },
  plugins: [
    require('@tailwindcss/forms'),
  ],
}
