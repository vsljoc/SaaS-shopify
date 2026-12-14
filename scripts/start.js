// Starts the app the way SETUP.md step 8 describes: web server, queue worker and scheduler.
// PHP: $PHP_BIN if set, else Homebrew's php@8.4 when installed (the packages need PHP <= 8.5), else `php`.
import { existsSync } from 'node:fs';
import concurrently from 'concurrently';

const brewPhp84 = '/opt/homebrew/opt/php@8.4/bin/php';
const php = process.env.PHP_BIN || (existsSync(brewPhp84) ? brewPhp84 : 'php');
const port = process.env.PORT || '8010';

const { result } = concurrently(
    [
        { name: 'server', command: `"${php}" artisan serve --host=127.0.0.1 --port=${port}`, prefixColor: '#93c5fd' },
        { name: 'queue', command: `"${php}" artisan queue:work`, prefixColor: '#c4b5fd' },
        { name: 'schedule', command: `"${php}" artisan schedule:work`, prefixColor: '#fdba74' },
    ],
    { killOthersOn: ['failure', 'success'] },
);

result.catch(() => process.exit(1));
