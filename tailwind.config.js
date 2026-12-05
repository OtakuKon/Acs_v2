/** @type {import('tailwindcss').Config} */
module.exports = {
    content: ['./**/*.php', './app/**/*.js'],
    theme: {
        extend: {
            fontFamily: {
                cairo: ['Cairo', 'Tahoma', 'sans-serif']
            }
        }
    },
    plugins: []
};
