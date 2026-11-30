import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import fs from 'node:fs';
import path from 'node:path';

function copySelfHostedFonts() {
    const srcDir = path.resolve(__dirname, 'resources/fonts');

    return {
        name: 'copy-darsora-fonts',
        writeBundle(outputOptions) {
            const outDir = outputOptions.dir || path.resolve(__dirname, 'public/build');
            const destDir = path.join(outDir, 'fonts');

            if (!fs.existsSync(srcDir)) {
                return;
            }

            fs.mkdirSync(destDir, { recursive: true });

            for (const entry of fs.readdirSync(srcDir)) {
                if (entry.endsWith('.woff2') || entry === 'OFL.txt') {
                    fs.copyFileSync(path.join(srcDir, entry), path.join(destDir, entry));
                }
            }
        },
        configureServer(server) {
            server.middlewares.use('/build/fonts', (req, res, next) => {
                const fileName = path.basename((req.url || '').split('?')[0]);
                const filePath = path.join(srcDir, fileName);

                if (fileName && fs.existsSync(filePath) && fs.statSync(filePath).isFile()) {
                    res.setHeader('Content-Type', fileName.endsWith('.woff2') ? 'font/woff2' : 'text/plain');
                    fs.createReadStream(filePath).pipe(res);
                    return;
                }

                next();
            });
        },
    };
}

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/print.css',
                'resources/css/pdf.css',
                'resources/js/app.js',
                'resources/js/portal.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
        copySelfHostedFonts(),
    ],
});
