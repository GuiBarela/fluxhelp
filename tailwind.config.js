import defaultTheme from 'tailwindcss/defaultTheme';
import twColors from 'tailwindcss/colors';
import forms from '@tailwindcss/forms';
import plugin from 'tailwindcss/plugin';

/*
 * Tema Fluxdesk (claro e escuro)
 * ------------------------------------------------------------------
 * As cores abaixo NÃO são fixas: cada tom vira uma variável CSS
 * (ex.: --c-gray-100) que muda de valor quando a <html> tem a classe "dark".
 * Assim todas as telas ganham modo escuro sem precisar de "dark:" em cada classe.
 *
 *  - gray   → cinzas neutros da marca (fundo, textos, bordas)
 *  - indigo → COR PRINCIPAL DA MARCA. Mantivemos o nome "indigo" porque as
 *             telas já usavam essas classes; "brand" é um apelido para a mesma cor.
 *             Os valores abaixo são só o padrão: a cor escolhida em Administração → Marca
 *             é calculada por App\Support\Brand e sobrescreve as variáveis --c-indigo-*
 *             num <style> no <head> (layouts/partials/head.blade.php).
 */

const SHADES = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

// Cinzas: claro = neutros; escuro = escala invertida, ajustada para fundo quase preto
const gray = {
    light: ['#fafafa', '#f4f4f5', '#e5e5e5', '#d4d4d4', '#a3a3a3', '#737373', '#525252', '#404040', '#262626', '#171717', '#0a0a0a'],
    dark: ['#232323', '#0e0e0e', '#2f2f2f', '#424242', '#6b6b6b', '#a3a3a3', '#c2c2c2', '#d6d6d6', '#e8e8e8', '#f5f5f5', '#fafafa'],
};

// Cor padrão da marca (#4f46e5), mesma escala gerada por App\Support\Brand::palette():
// no escuro os tons claros viram fundos escuros e os de texto ficam mais vivos
const brand = {
    light: ['#f1f0fd', '#e3e1fb', '#c7c4f7', '#a39ff1', '#7b74ec', '#4f46e5', '#4139bc', '#342e97', '#292477', '#201c5c', '#141239'],
    dark: ['#18162e', '#1c1a3d', '#252259', '#322d84', '#7b74ec', '#4f46e5', '#7b74ec', '#a39ff1', '#c7c4f7', '#e3e1fb', '#f1f0fd'],
};

// Demais cores (status, alertas): no escuro, fundos claros viram escuros e textos escuros viram claros.
// Os tons do meio (400–600) ficam iguais para botões e destaques continuarem fortes.
const DARK_MIRROR = { 50: 950, 100: 900, 200: 800, 300: 700, 400: 400, 500: 500, 600: 600, 700: 300, 800: 200, 900: 100, 950: 50 };
const PALETTES = ['red', 'orange', 'amber', 'yellow', 'green', 'blue', 'sky', 'purple', 'pink'];

const rgb = (hex) => {
    const n = parseInt(hex.replace('#', ''), 16);
    return `${(n >> 16) & 255} ${(n >> 8) & 255} ${n & 255}`;
};

const lightVars = {};
const darkVars = {};
const themed = {};

const register = (name, lightHex, darkHex) => {
    themed[name] = {};
    SHADES.forEach((shade, i) => {
        lightVars[`--c-${name}-${shade}`] = rgb(lightHex[i]);
        darkVars[`--c-${name}-${shade}`] = rgb(darkHex[i]);
        themed[name][shade] = `rgb(var(--c-${name}-${shade}) / <alpha-value>)`;
    });
};

register('gray', gray.light, gray.dark);
register('indigo', brand.light, brand.dark);
PALETTES.forEach((name) => {
    const p = twColors[name];
    register(name, SHADES.map((s) => p[s]), SHADES.map((s) => p[DARK_MIRROR[s]]));
});

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',

    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './app/**/*.php', // cores dos badges vêm dos Enums
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                ...themed,
                brand: themed.indigo,
            },
        },
    },

    plugins: [
        forms,
        plugin(({ addBase }) => {
            addBase({ ':root': lightVars, '.dark': darkVars });
        }),
    ],
};
