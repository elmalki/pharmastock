import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';
import typography from '@tailwindcss/typography';

const marque = {
    50: '#eef8f2', 100: '#d5eedf', 200: '#addcc2', 300: '#7cc39f', 400: '#4aa57a', 500: '#2a8a5f',
    600: '#0b6b3f', 700: '#095a35', 800: '#0a4a2d', 900: '#063d24', 950: '#033d22',
};

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './vendor/laravel/jetstream/**/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
    ],

    theme: {
        extend: {
            fontFamily: {
                // Règle KMT : Aptos Narrow (Archivo Narrow sur le web) pour le latin et les chiffres, Noto Kufi Arabic pour l'arabe.
                sans: ['"Aptos Narrow"', '"Archivo Narrow"', '"Noto Kufi Arabic"', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                // Les pages utilisent « indigo » comme couleur principale : il prend le vert de Lfarmaçien.
                indigo: marque,
                marque,
            },
        },
    },

    plugins: [forms, typography],
};
