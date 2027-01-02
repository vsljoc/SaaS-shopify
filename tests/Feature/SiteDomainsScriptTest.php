<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** deploy/hosterdaddy/site-domains.sh on a pretend server: its own folder, with stand-ins for Nginx, Certbot and Studio. */
final class SiteDomainsScriptTest extends TestCase
{
    private string $root;

    private string $bash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bash = PHP_OS_FAMILY === 'Windows' ? 'C:\\Program Files\\Git\\bin\\bash.exe' : '/bin/bash';
        if (! is_file($this->bash)) {
            $this->markTestSkipped('Bash is not here.');
        }
        $this->root = str_replace('\\', '/', sys_get_temp_dir()).'/studio-domains-'.bin2hex(random_bytes(6));
        foreach (['bin', 'say', 'etc/nginx/snippets', 'etc/nginx/sites-available', 'etc/nginx/sites-enabled', 'etc/nginx/conf.d', 'etc/letsencrypt/renewal'] as $folder) {
            mkdir($this->root.'/'.$folder, 0755, true);
        }
        $this->put('etc/nginx/snippets/studio-app.conf', '');
        $this->put('etc/nginx/nginx.conf', "http {\n    # server_names_hash_bucket_size 64;\n}\n");
        foreach ([
            'flock' => 'exit 0',
            'systemctl' => 'echo "$*" >> "$R/reloads"',
            'openssl' => 'for last; do :; done; ! grep -q old "$last"',
            // Like Nginx: one certificate that is missing, or one name it cannot take, and nothing is accepted.
            'nginx' => <<<'SH'
                [[ -e $R/say/broken ]] && { echo 'a mistake of somebody else' >&2; exit 1; }
                shopt -s nullglob
                files=("$R"/etc/nginx/studio-domains/*.conf)
                (( ${#files[@]} )) || exit 0
                if [[ -e $R/say/refuse ]] && grep -qFf "$R/say/refuse" "${files[@]}"; then echo refused >&2; exit 1; fi
                while read -r _ path; do [[ -s $R${path%;} ]] || { echo "no $path" >&2; exit 1; }; done < <(grep -h 'ssl_certificate ' "${files[@]}")
                exit 0
                SH,
            'certbot' => <<<'SH'
                while (( $# )); do [[ $1 == -d ]] && name=$2; shift; done
                echo "$name" >> "$R/asked"
                [[ -s $R/say/$name ]] && { cat "$R/say/$name"; exit 1; }
                mkdir -p "$R/etc/letsencrypt/live/studio-site-$name"
                echo new | tee "$R/etc/letsencrypt/live/studio-site-$name/fullchain.pem" > "$R/etc/letsencrypt/live/studio-site-$name/privkey.pem"
                echo x > "$R/etc/letsencrypt/renewal/studio-site-$name.conf"
                SH,
            'runuser' => 'case "$*" in *leading-here*) cat "$R/names" ;; *certificates*) cat > "$R/told" ;; esac',
        ] as $program => $does) {
            $this->put('bin/'.$program, "#!/usr/bin/env bash\nR=\$STUDIO_DOMAINS_ROOT\n".$does."\n");
            chmod($this->root.'/bin/'.$program, 0755);
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->root)) {
            (new Filesystem)->deleteDirectory($this->root);
        }
        parent::tearDown();
    }

    private function put(string $file, string $text): void
    {
        if (! is_dir(dirname($this->root.'/'.$file))) {
            mkdir(dirname($this->root.'/'.$file), 0755, true);
        }
        file_put_contents($this->root.'/'.$file, $text);
    }

    private function text(string $file): string
    {
        return is_file($this->root.'/'.$file) ? (string) file_get_contents($this->root.'/'.$file) : '';
    }

    /** @param list<string> $names @return list<string> names asked for in this run */
    private function go(array $names, int $code = 0, ?string $list = null, int $new = 40): array
    {
        $this->put('names', $list ?? implode("\n", [...$names, 'total '.count($names)])."\n");
        foreach (['asked', 'told', 'reloads'] as $file) {
            @unlink($this->root.'/'.$file);
        }
        $root = PHP_OS_FAMILY === 'Windows' ? '/'.strtolower($this->root[0]).substr($this->root, 2) : $this->root;
        $run = new Process([$this->bash, '-c', 'PATH="$STUDIO_DOMAINS_ROOT/bin:$PATH" bash deploy/hosterdaddy/site-domains.sh'], dirname(__DIR__, 2), ['STUDIO_DOMAINS_ROOT' => $root, 'STUDIO_DOMAINS_NEW' => (string) $new], null, 400);
        $run->run();
        $this->assertSame($code, $run->getExitCode(), $run->getOutput().$run->getErrorOutput());

        return array_values(array_filter(explode("\n", $this->text('asked'))));
    }

    private function certificate(string $name, string $text = 'new'): void
    {
        $this->put('etc/letsencrypt/live/studio-site-'.$name.'/fullchain.pem', $text);
        $this->put('etc/letsencrypt/live/studio-site-'.$name.'/privkey.pem', $text);
        $this->put('etc/letsencrypt/renewal/studio-site-'.$name.'.conf', 'x');
    }

    private function answers(string $name): bool
    {
        return str_contains($this->text('etc/nginx/studio-domains/'.$name.'.conf'), 'listen 443');
    }

    public function test_one_bad_name_does_not_stop_the_others(): void
    {
        $this->put('say/caa.example', "CAA record for caa.example prevents issuance\n");
        $this->put('say/gone.example', "DNS problem: NXDOMAIN looking up A for gone.example\n");
        $this->put('say/proxy.example', "Type: unauthorized\nInvalid response from http://proxy.example/\n");
        $this->put('say/often.example', "too many failed authorizations (5) for \"often.example\" in the last 1h0m0s\n");
        $this->put('say/refuse', "server_name refused.example;\n");
        $all = ['a.example', 'caa.example', 'gone.example', 'often.example', 'proxy.example', 'refused.example', 'z.example'];
        $asked = $this->go($all);
        $this->assertSame(array_values(array_diff($all, ['refused.example'])), $asked);
        $this->assertTrue($this->answers('a.example') && $this->answers('z.example'));
        $this->assertFalse($this->answers('caa.example'));
        $told = explode("\n", trim($this->text('told')));
        sort($told);
        $this->assertSame(['a.example ok', 'caa.example caa', 'gone.example dns', 'often.example limited', 'proxy.example unreachable', 'refused.example refused', 'z.example ok'], $told);
        $this->assertLessThanOrEqual(3, substr_count($this->text('reloads'), 'reload'));

        // Those that failed wait; a new one does not.
        $this->assertSame(['new.example'], $this->go([...$all, 'new.example']));
        // After its hour a name is asked for again, and after a second failure it waits two hours.
        touch($this->root.'/var/lib/studio-domains/caa.example.failed', time() - 3700);
        $this->assertSame(['caa.example'], $this->go($all));
        touch($this->root.'/var/lib/studio-domains/caa.example.failed', time() - 3700);
        $this->assertSame([], $this->go($all));
        unlink($this->root.'/say/caa.example');
        touch($this->root.'/var/lib/studio-domains/caa.example.failed', time() - 7300);
        $this->go($all);
        $this->assertTrue($this->answers('caa.example'));
    }

    public function test_hundreds_of_names_stay_and_new_ones_take_turns(): void
    {
        $many = array_map(static fn (int $i): string => sprintf('shop%03d.example', $i), range(1, 305));
        foreach ($many as $name) {
            $this->certificate($name);
        }
        $this->assertSame([], $this->go($many));
        $this->assertCount(305, glob($this->root.'/etc/nginx/studio-domains/*.conf'));
        $this->assertSame(1, substr_count($this->text('reloads'), 'reload'));

        $new = ['n1.example', 'n2.example', 'n3.example', 'n4.example', 'n5.example'];
        $this->put('say/n1.example', "Invalid response\n");
        $few = [...array_slice($many, 0, 3), ...$new];
        $this->assertSame(['n1.example', 'n2.example'], $this->go($few, new: 2));
        $this->assertSame(['n3.example', 'n4.example'], $this->go($few, new: 2));
        $this->assertSame(['n5.example'], $this->go($few, new: 2));
        $this->go($few);
        $this->assertSame('', $this->text('reloads'), 'Nothing new, so Nginx is left alone.');
    }

    public function test_trouble_elsewhere_changes_nothing_and_is_nobodys_fault(): void
    {
        $this->certificate('a.example');
        $this->go(['a.example']);
        // No answer, or half of one.
        foreach (['', "a.example\n", "a.example\ntotal 2\n", "An error\ntotal 0\n"] as $list) {
            $this->go([], 1, $list);
            $this->assertTrue($this->answers('a.example'));
        }
        $this->put('say/broken', '');
        $this->go(['b.example'], 1);
        $this->assertTrue($this->answers('a.example'));
        unlink($this->root.'/say/broken');
        // The certificate authority is away: everybody waits, and nobody is counted as failed.
        $this->put('say/b.example', "HTTPSConnectionPool: Max retries exceeded with url\n");
        $this->assertSame(['b.example'], $this->go(['a.example', 'b.example', 'c.example']));
        $this->assertSame([], $this->go(['a.example', 'b.example', 'c.example']));
        $this->assertSame([], glob($this->root.'/var/lib/studio-domains/*.failed'));
        $this->assertSame('', $this->text('told'));
        unlink($this->root.'/say/b.example');
        touch($this->root.'/var/lib/studio-domains/paused', time() - 3700);
        $this->assertSame(['b.example', 'c.example'], $this->go(['a.example', 'b.example', 'c.example']));
    }

    public function test_lost_and_old_certificates_are_made_again_and_names_that_left_come_back(): void
    {
        foreach (['a.example', 'b.example', 'old.example'] as $name) {
            $this->certificate($name);
        }
        $this->go(['a.example', 'b.example', 'old.example']);
        // Without its file Nginx would load nothing at all.
        (new Filesystem)->deleteDirectory($this->root.'/etc/letsencrypt/live/studio-site-a.example');
        $this->certificate('old.example', 'old');
        touch($this->root.'/etc/letsencrypt/live/studio-site-old.example/fullchain.pem', time() - 89 * 86400);
        $this->assertSame(['a.example', 'old.example'], $this->go(['a.example', 'b.example', 'old.example']));
        $this->assertTrue($this->answers('a.example') && $this->answers('b.example') && $this->answers('old.example'));

        $this->go(['a.example', 'old.example']);
        $this->assertFileDoesNotExist($this->root.'/etc/nginx/studio-domains/b.example.conf');
        $this->assertFileDoesNotExist($this->root.'/etc/letsencrypt/renewal/studio-site-b.example.conf');
        $this->assertSame([], $this->go(['a.example', 'b.example', 'old.example']));
        $this->assertTrue($this->answers('b.example'));
        $this->assertFileExists($this->root.'/etc/letsencrypt/renewal/studio-site-b.example.conf');
    }

    public function test_names_of_other_projects_are_left_alone(): void
    {
        $this->put('etc/nginx/sites-available/other', "server { listen 80; server_name other.example\n  www.other.example; }\nserver { server_name *.wild.example; } # server_name free.example;\n");
        // Linked, as Nginx is set up everywhere.
        if (! @symlink($this->root.'/etc/nginx/sites-available/other', $this->root.'/etc/nginx/sites-enabled/other')) {
            copy($this->root.'/etc/nginx/sites-available/other', $this->root.'/etc/nginx/sites-enabled/other');
        }
        $asked = $this->go(['another.example', 'free.example', 'my-other.example', 'other.example', 'shop.wild.example', 'www.other.example', 'bad;name']);
        $this->assertSame(['another.example', 'free.example', 'my-other.example'], $asked);
        $this->assertStringContainsString('shop.wild.example used', $this->text('told'));
        $this->assertFileDoesNotExist($this->root.'/etc/nginx/studio-domains/other.example.conf');
    }
}
