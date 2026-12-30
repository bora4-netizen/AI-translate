/** @type {import('tailwindcss').Config} */
module.exports = {
  content: [
    "./index.html",
    "./src/**/*.{js,ts,jsx,tsx}",
  ],
  theme: {
    extend: {
      colors: {
        purple: {
          100: "#faf5ff",
          200: "#f2e8ff",
          300: "#e9d8fd",
          400: "#d8b4fe",
          500: "#c084fc",
          600: "#a855f7",
          700: "#9333ea",
          800: "#7e22ce",
          900: "#6b21a8",
        },
        blue: {
          100: "#eff6ff",
          200: "#e0f2fe",
          300: "#bae6fd",
          400: "#7fc8ff",
          500: "#22d3ee",
          600: "#06b6d4",
          700: "#0891b2",
          800: "#0e7490",
          900: "#0f6232",
        },
      },
      fontFamily: {
        kantumruy: ["Kantumruy Pro", "Noto Sans Khmer", "Noto Sans", "sans-serif"],
        inter: ["Inter", "sans-serif"],
      },
    },
  },
  plugins: [],
}
/** @type {import('postcss').Plugin[]} */
