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
                // The tool: alerts, search, strict forms and jobs that slide in (layouts/admin.blade.php).
                'resources/js/tool.js',
                'resources/js/ai-playground.js',
                // Plans and paying, one light page of its own (layouts/pay.blade.php).
                'resources/css/checkout.css',
                'resources/js/checkout.js',
                // The sales page's stock example and the public cart (layouts/buy.blade.php).
                'resources/js/sales.js',
                // Built-in video meeting page (LiveKit client); only on /meet/{key}.
                'resources/js/meet.js',
                // Tenant storefronts and websites (the four templates).
                'resources/css/storefront.css',
                'resources/css/hotel.css',
                'resources/js/storefront.js',
                // Store catalogue: filters, load more, tabs, gallery, variant pickers, sticky buy bar.
                'resources/js/storefront-catalogue.js',
                // Checkout delivery charge and the pay page (Razorpay Checkout.js); only on those pages.
                'resources/js/storefront-checkout.js',
                // Site admin: shipping rows, webhook copy buttons, tracking link helper.
                'resources/js/admin-ops.js',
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
