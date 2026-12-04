import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                // Platform: public site, sign-in, onboarding, site admin and platform console.
                'resources/css/platform.css',
                'resources/js/platform.js',
                // Tenant storefronts and websites (the four templates).
                'resources/css/storefront.css',
                'resources/js/storefront.js',
                // Store catalogue: filters, load more, tabs, gallery, variant pickers, sticky buy bar.
                'resources/js/storefront-catalogue.js',
                // Visual page editor (Alpine, editor only) and its script inside the preview frame.
                'resources/js/editor.js',
                'resources/js/editor-frame.js',
                // Legacy Tailwind entry, kept until no view references it.
                'resources/css/app.css',
                'resources/js/app.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
