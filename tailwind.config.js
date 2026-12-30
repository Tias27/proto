import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/**
 * Bahasa visual: bingkai teal yang membungkus lembar kerja putih bersudut besar, latar berwarna lembut,
 * tombol dan input berbentuk pil, huruf bulat (Nunito). Arti warna status mengikuti DESIGN 17.1.
 * @type {import('tailwindcss').Config}
 */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
        './app/**/*.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['"Nunito Variable"', 'Nunito', ...defaultTheme.fontFamily.sans],
                mono: ['ui-monospace', 'Cascadia Mono', 'Consolas', ...defaultTheme.fontFamily.mono],
            },
            colors: {
                // Teks dan garis: abu kebiruan ke navy.
                ink: {
                    50: '#F4F7FA', 100: '#E9EEF4', 200: '#D6DEE8', 300: '#B7C3D3', 400: '#8C9AB0', 500: '#66758F',
                    600: '#4F5D7A', 700: '#3B4864', 800: '#2C3854', 900: '#22304F', 950: '#161F36',
                },
                // Aksen aksi dan bingkai: teal laut.
                brand: {
                    50: '#EEF7F6', 100: '#D7EEEC', 200: '#B0DDD9', 300: '#7FC6C1', 400: '#4BA9A4', 500: '#2E8F8B',
                    600: '#23767E', 700: '#1D6068', 800: '#194F56', 900: '#163F45', 950: '#0C282C',
                },
                mist: '#E8F4F3',
            },
            borderRadius: {
                sheet: '1.75rem',
                panel: '1.25rem',
            },
            boxShadow: {
                soft: '0 1px 2px rgba(34, 48, 79, 0.04), 0 8px 24px -12px rgba(29, 96, 104, 0.18)',
            },
        },
    },

    plugins: [forms],
};
