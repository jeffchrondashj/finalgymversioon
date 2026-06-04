/** @type {import('tailwindcss').Config} */
module.exports = {
  content: [
    "./public/**/*.php",         // all PHP files in public
    "./public/**/*.html",        // if you have any
    "./src/**/*.{html,js,php}",  // if classes are in other folders
    // Add more paths if needed, e.g. "./views/**/*.php"
  ],
  theme: {
    extend: {},
  },
  plugins: [],
}