// Starts the app the way SETUP.md step 8 describes: web server, queue worker and scheduler.
// PHP: $PHP_BIN if set, else Homebrew's php@8.4 when installed (the packages need PHP <= 8.5), else `php`.
import { existsSync, readFileSync, rmSync } from 'node:fs';
import concurrently from 'concurrently';

const brewPhp84 = '/opt/homebrew/opt/php@8.4/bin/php';
const php = process.env.PHP_BIN || (existsSync(brewPhp84) ? brewPhp84 : 'php');
const envFile = new URL('../.env', import.meta.url);
const configuredUrl = existsSync(envFile)
    ? readFileSync(envFile, 'utf8').match(/^APP_URL=(.+)$/m)?.[1].trim().replace(/^['"]|['"]$/g, '')
    : undefined;
let configuredPort;
try {
    configuredPort = configuredUrl ? new URL(configuredUrl).port : undefined;
} catch {
    configuredPort = undefined;
}
const port = process.env.PORT || configuredPort || '8010';

const manifest = new URL('../public/build/manifest.json', import.meta.url);
if (!existsSync(manifest)) {
    console.error('Built frontend assets are missing. Run npm run build before npm start.');
    process.exit(1);
}

// A crashed Vite dev server can leave this marker behind and make Laravel load CSS from a dead port.
rmSync(new URL('../public/hot', import.meta.url), { force: true });

const { result } = concurrently(
    [
        { name: 'server', command: `"${php}" artisan serve --host=127.0.0.1 --port=${port}`, prefixColor: '#93c5fd' },
        { name: 'queue', command: `"${php}" artisan queue:work database`, prefixColor: '#c4b5fd' },
        { name: 'provisioning', command: `"${php}" artisan queue:work provisioning --queue=default --tries=4`, prefixColor: '#a5b4fc' },
        { name: 'schedule', command: `"${php}" artisan schedule:work`, prefixColor: '#fdba74' },
    ],
    { killOthersOn: ['failure', 'success'] },
);

result.catch(() => process.exit(1));
