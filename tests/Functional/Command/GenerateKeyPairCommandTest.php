<?php

declare(strict_types=1);

namespace League\Bundle\OAuth2ServerBundle\Tests\Functional\Command;

use League\Bundle\OAuth2ServerBundle\Command\GenerateKeyPairCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

class GenerateKeyPairCommandTest extends TestCase
{
    public function testItGeneratesKeyPair(): void
    {
        $privateKeyFile = tempnam(sys_get_temp_dir(), 'private_');
        $publicKeyFile = tempnam(sys_get_temp_dir(), 'public_');

        // tempnam() actually create the files, but we have to simulate they don't exist
        unlink($privateKeyFile);
        unlink($publicKeyFile);

        $tester = new CommandTester(
            new GenerateKeyPairCommand(
                new Filesystem(),
                $privateKeyFile,
                $publicKeyFile,
                'dummy'
            )
        );

        $returnCode = $tester->execute([], ['interactive' => false]);
        $this->assertSame(0, $returnCode);

        $privateKey = file_get_contents($privateKeyFile);
        $publicKey = file_get_contents($publicKeyFile);
        $this->assertStringContainsString('Done!', $tester->getDisplay(true));
        $this->assertNotFalse($privateKey);
        $this->assertNotFalse($publicKey);
        $this->assertStringContainsString('PRIVATE KEY', $privateKey);
        $this->assertStringContainsString('PUBLIC KEY', $publicKey);

        // Encryption / decryption test
        $payload = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit.';
        openssl_public_encrypt($payload, $encryptedData, openssl_pkey_get_public($publicKey));
        openssl_private_decrypt($encryptedData, $decryptedData, openssl_pkey_get_private($privateKey, 'dummy'));
        $this->assertSame($payload, $decryptedData);
    }

    public function testOverwriteAndSkipCannotBeCombined(): void
    {
        $privateKeyFile = tempnam(sys_get_temp_dir(), 'private_');
        $publicKeyFile = tempnam(sys_get_temp_dir(), 'public_');

        file_put_contents($privateKeyFile, 'foobar');
        file_put_contents($publicKeyFile, 'foobar');

        $tester = new CommandTester(
            new GenerateKeyPairCommand(
                new Filesystem(),
                $privateKeyFile,
                $publicKeyFile,
                null
            )
        );
        $input = ['--overwrite' => true, '--skip-if-exists' => true];
        $returnCode = $tester->execute($input, ['interactive' => false]);
        $this->assertSame(1, $returnCode);
        $this->assertStringContainsString(
            'Both options `--skip-if-exists` and `--overwrite` cannot be combined.',
            $tester->getDisplay(true)
        );

        $privateKey = file_get_contents($privateKeyFile);
        $publicKey = file_get_contents($publicKeyFile);
        $this->assertStringContainsString('foobar', $privateKey);
        $this->assertStringContainsString('foobar', $publicKey);
    }

    public function testNoOverwriteDoesNotOverwrite(): void
    {
        $privateKeyFile = tempnam(sys_get_temp_dir(), 'private_');
        $publicKeyFile = tempnam(sys_get_temp_dir(), 'public_');

        file_put_contents($privateKeyFile, 'foobar');
        file_put_contents($publicKeyFile, 'foobar');

        $tester = new CommandTester(
            new GenerateKeyPairCommand(
                new Filesystem(),
                $privateKeyFile,
                $publicKeyFile,
                null
            )
        );

        $returnCode = $tester->execute([], ['interactive' => false]);
        $this->assertSame(1, $returnCode);
        $this->assertStringContainsString(
            'Your keys already exist. Use the `--overwrite` option to force regeneration.',
            preg_replace('/\s+/', ' ', $tester->getDisplay(true))
        );

        $privateKey = file_get_contents($privateKeyFile);
        $publicKey = file_get_contents($publicKeyFile);
        $this->assertStringContainsString('foobar', $privateKey);
        $this->assertStringContainsString('foobar', $publicKey);
    }

    public function testOverwriteActuallyOverwrites(): void
    {
        $privateKeyFile = tempnam(sys_get_temp_dir(), 'private_');
        $publicKeyFile = tempnam(sys_get_temp_dir(), 'public_');

        file_put_contents($privateKeyFile, 'foobar');
        file_put_contents($publicKeyFile, 'foobar');

        $tester = new CommandTester(
            new GenerateKeyPairCommand(
                new Filesystem(),
                $privateKeyFile,
                $publicKeyFile,
                null
            )
        );

        $returnCode = $tester->execute(['--overwrite' => true], ['interactive' => false]);
        $privateKey = file_get_contents($privateKeyFile);
        $publicKey = file_get_contents($publicKeyFile);

        $this->assertSame(0, $returnCode);
        $this->assertStringContainsString('PRIVATE KEY', $privateKey);
        $this->assertStringContainsString('PUBLIC KEY', $publicKey);
    }

    public function testSkipIfExistsWritesIfNotExists(): void
    {
        $privateKeyFile = tempnam(sys_get_temp_dir(), 'private_');
        $publicKeyFile = tempnam(sys_get_temp_dir(), 'public_');

        // tempnam() actually create the files, but we have to simulate they don't exist
        unlink($privateKeyFile);
        unlink($publicKeyFile);

        $tester = new CommandTester(
            new GenerateKeyPairCommand(
                new Filesystem(),
                $privateKeyFile,
                $publicKeyFile,
                null
            )
        );

        $this->assertSame(0, $tester->execute(['--skip-if-exists' => true], ['interactive' => false]));
        $this->assertStringContainsString('Done!', $tester->getDisplay(true));
        $privateKey = file_get_contents($privateKeyFile);
        $publicKey = file_get_contents($publicKeyFile);
        $this->assertStringContainsString('PRIVATE KEY', $privateKey);
        $this->assertStringContainsString('PUBLIC KEY', $publicKey);
    }

    public function testSkipIfExistsDoesNothingIfExists(): void
    {
        $privateKeyFile = tempnam(sys_get_temp_dir(), 'private_');
        $publicKeyFile = tempnam(sys_get_temp_dir(), 'public_');

        file_put_contents($privateKeyFile, 'foobar');
        file_put_contents($publicKeyFile, 'foobar');

        $tester = new CommandTester(
            new GenerateKeyPairCommand(
                new Filesystem(),
                $privateKeyFile,
                $publicKeyFile,
                null
            )
        );

        $this->assertSame(0, $tester->execute(['--skip-if-exists' => true], ['interactive' => false]));
        $this->assertStringContainsString(
            'Your key files already exist, they won\'t be overridden.',
            $tester->getDisplay(true)
        );

        $privateKey = file_get_contents($privateKeyFile);
        $publicKey = file_get_contents($publicKeyFile);
        $this->assertStringContainsString('foobar', $privateKey);
        $this->assertStringContainsString('foobar', $publicKey);
    }
}
