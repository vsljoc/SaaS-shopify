import { rmSync } from 'node:fs';

// Laravel prefers this marker over public/build even after a successful Vite build.
rmSync(new URL('../public/hot', import.meta.url), { force: true });
