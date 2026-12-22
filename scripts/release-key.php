<?php

declare(strict_types=1);

/**
 * The key pair that signs the releases. The secret half stays on the
 * developer's machine, the public half is built into the CMS.
 *
 *   php scripts/release-key.php create            new key, never replaces one
 *   php scripts/release-key.php sign <directory>  writes manifest.sig
 */
$keyFile = getenv('CMS_RELEASE_KEY') ?: getenv('HOME').'/.config/pixeldesigns-cms/release.key';
$command = $argv[1] ?? '';

if ($command === 'create') {
    if (is_file($keyFile)) {
        fwrite(STDERR, "There is already a key: {$keyFile}\n");
        exit(1);
    }

    if (! is_dir(dirname($keyFile))) {
        mkdir(dirname($keyFile), 0700, true);
    }

    $pair = sodium_crypto_sign_keypair();
    touch($keyFile);
    chmod($keyFile, 0600);
    file_put_contents($keyFile, base64_encode(sodium_crypto_sign_secretkey($pair))."\n");

    echo 'Secret key: '.$keyFile."\n";
    echo 'Public key for config/cms.php: '.base64_encode(sodium_crypto_sign_publickey($pair))."\n";
    exit(0);
}

if ($command === 'sign' && is_file(($argv[2] ?? '').'/manifest.json')) {
    if (! is_file($keyFile)) {
        fwrite(STDERR, "WARNING: no release key found, this release is NOT signed and cannot be used for updating.\n");
        exit(0);
    }

    $secret = (string) base64_decode(trim((string) file_get_contents($keyFile)), true);

    if (strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
        fwrite(STDERR, "The release key is damaged: {$keyFile}\n");
        exit(1);
    }

    $manifest = (string) file_get_contents($argv[2].'/manifest.json');
    file_put_contents($argv[2].'/manifest.sig', base64_encode(sodium_crypto_sign_detached($manifest, $secret))."\n");
    echo "manifest.sig: signed\n";
    exit(0);
}

fwrite(STDERR, "Usage: php scripts/release-key.php create | sign <directory>\n");
exit(1);
