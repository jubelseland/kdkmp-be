import { defineConfig } from "vite";
import laravel from "laravel-vite-plugin";
import tailwindcss from "@tailwindcss/vite";

export default defineConfig({
    plugins: [
        laravel({
            input: [
                "resources/css/app.css",
                "resources/js/app.js",
                "resources/css/landing.css",
                "resources/js/landing.js",
                "resources/css/brands/digikop/app.css",
                "resources/css/brands/digikop/landing.css",
                "resources/js/brands/digikop/landing.js",
                "resources/css/filament/admin/theme.css",
                "resources/css/filament/koperasi/theme.css",
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        cors: true,
    },
});
