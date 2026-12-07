<?php

// Run locally. Credentials remain outside the repository; uploaded releases are private.
require __DIR__.'/../../vendor/autoload.php';

$secrets = $argv[1] ?? throw new RuntimeException('Pass the protected secrets directory.');
$archive = $argv[2] ?? throw new RuntimeException('Pass the release archive.');
$env = Dotenv\Dotenv::parse(file_get_contents($secrets.'/spaces.env'));
$client = new Aws\S3\S3Client([
    'version' => 'latest', 'region' => $env['AWS_DEFAULT_REGION'],
    'endpoint' => $env['AWS_ENDPOINT'],
    'credentials' => ['key' => $env['AWS_ACCESS_KEY_ID'], 'secret' => $env['AWS_SECRET_ACCESS_KEY']],
]);
$key = 'deployment/'.bin2hex(random_bytes(12)).'.tar.gz';
$client->putObject(['Bucket' => $env['AWS_BUCKET'], 'Key' => $key, 'SourceFile' => $archive, 'ACL' => 'private']);
$command = $client->getCommand('GetObject', ['Bucket' => $env['AWS_BUCKET'], 'Key' => $key]);
$url = (string) $client->createPresignedRequest($command, '+20 minutes')->getUri();
file_put_contents($secrets.'/release-url.txt', $url);
file_put_contents($secrets.'/release-key.txt', $key);
echo "Private release uploaded. Short-lived download URL saved locally.\n";
