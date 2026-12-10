import js from '@eslint/js';
import globals from 'globals';

export default [
    {
        ignores: ['frontend/js/**', 'node_modules/**', 'vendor/**'],
    },
    js.configs.recommended,
    {
        files: ['frontend/src/js/**/*.js'],
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'module',
            globals: {
                ...globals.browser,
                ...globals.jquery,
            },
        },
    },
    {
        files: ['adminmenu/js/**/*.js'],
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'script',
            globals: {
                ...globals.browser,
                ...globals.jquery,
            },
        },
    },
    {
        files: ['Gruntfile.js'],
        languageOptions: {
            sourceType: 'commonjs',
            globals: globals.node,
        },
    },
];
