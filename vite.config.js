import { networkInterfaces } from 'node:os';
import { fileURLToPath, URL } from 'node:url';
import { defineConfig } from 'vite';
import inertia from '@inertiajs/vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

const devServerPort = Number(process.env.VITE_DEV_SERVER_PORT || 5173);
const devServerHost = process.env.VITE_DEV_SERVER_HOST || firstPrivateIpv4Address() || 'localhost';
const devServerOrigin = process.env.VITE_DEV_SERVER_ORIGIN || `http://${devServerHost}:${devServerPort}`;

const localDevOrigins = [
    /^https?:\/\/(?:.+\.)?localhost(?::\d+)?$/,
    /^https?:\/\/127(?:\.\d{1,3}){3}(?::\d+)?$/,
    /^https?:\/\/\[::1\](?::\d+)?$/,
    /^https?:\/\/192\.168\.\d{1,3}\.\d{1,3}(?::\d+)?$/,
    /^https?:\/\/10\.\d{1,3}\.\d{1,3}\.\d{1,3}(?::\d+)?$/,
    /^https?:\/\/172\.(?:1[6-9]|2\d|3[0-1])\.\d{1,3}\.\d{1,3}(?::\d+)?$/,
];

function firstPrivateIpv4Address() {
    for (const addresses of Object.values(networkInterfaces())) {
        for (const address of addresses || []) {
            if (address.family === 'IPv4' && ! address.internal && isPrivateIpv4Address(address.address)) {
                return address.address;
            }
        }
    }

    return null;
}

function isPrivateIpv4Address(address) {
    return /^(?:10\.|192\.168\.|172\.(?:1[6-9]|2\d|3[0-1])\.)/.test(address);
}

export default defineConfig({
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
            '@tanstack/react-router': fileURLToPath(new URL('./resources/js/vendor/tanstack-react-router.tsx', import.meta.url)),
        },
    },
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/app.tsx',
                'resources/js/password-strength-reset.ts',
                'resources/css/filament/admin/theme.css',
            ],
            refresh: true,
        }),
        inertia({ ssr: false }),
        react(),
        tailwindcss(),
    ],
    server: {
        host: true,
        origin: devServerOrigin,
        cors: {
            origin: localDevOrigins,
        },
        watch: {
            ignored: [
                '**/node_modules/**',
                '**/storage/**',
                // Keep vendor CSS watchable because Filament's admin theme imports it.
                '**/vendor/**/*.php',
                '**/vendor/**/resources/lang/**',
                '**/vendor/**/tests/**',
            ],
        },
    },
});
