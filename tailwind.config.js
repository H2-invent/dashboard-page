/** @type {import('tailwindcss').Config} */
module.exports = {
  // Tailwind erzeugt nur Klassen, die hier gefunden werden.
  // app_links.yaml gehört dazu, weil die Kachel-Farben (color: 'from-… to-…') dort stehen.
  content: [
    './templates/**/*.html.twig',
    './src/**/*.php',
    './config/packages/app_links.yaml',
  ],
  theme: {
    extend: {
      fontFamily: {
        sans: ['Inter', 'ui-sans-serif', 'system-ui'],
      },
    },
  },
  plugins: [],
};
