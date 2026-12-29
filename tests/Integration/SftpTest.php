<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Envoi et réception de fichiers par SFTP. Un fichier absent est une exception de transfert, journalisée en
 * warning (demande à revoir) ; la connexion SFTP reste utilisable.
 */
final class SftpTest extends SshManagerTestCase {
    private \sshmanager $host;
    private string $remote;
    private string $local;

    protected function setUp(): void {
        parent::setUp();
        $this->requireSshTarget();
        $this->host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'));
        $suffix = bin2hex(random_bytes(4));
        $this->remote = '/tmp/sshm-sftp-' . $suffix;
        $this->local = sys_get_temp_dir() . '/sshm-sftp-' . $suffix;
    }

    protected function tearDown(): void {
        if (isset($this->host)) {
            $this->runCommand($this->host, 'rm -f ' . escapeshellarg($this->remote));
        }
        if (isset($this->local)) {
            foreach (glob($this->local . '*') ?: [] as $file) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    private function remoteContent(): string {
        return $this->runCommand($this->host, 'cat ' . escapeshellarg($this->remote))->output;
    }

    public function testUploadFileWritesRemoteFile(): void {
        file_put_contents($this->local, "contenu envoyé\n");

        \sshmanager::uploadFile($this->host->getId(), $this->local, $this->remote);

        $this->assertSame('contenu envoyé', $this->remoteContent());
    }

    public function testUploadFileResumesPartialUpload(): void {
        file_put_contents($this->local . '-debut', 'Hello');
        file_put_contents($this->local, 'Hello World');
        \sshmanager::uploadFile($this->host->getId(), $this->local . '-debut', $this->remote);

        \sshmanager::uploadFile($this->host->getId(), $this->local, $this->remote, true);

        $this->assertSame('Hello World', $this->remoteContent());
    }

    public function testUploadFileWithMissingLocalFileIsRejected(): void {
        $message = 'Local file missing or unreadable: ' . $this->local . '-absent';

        try {
            \sshmanager::uploadFile($this->host->getId(), $this->local . '-absent', $this->remote);
            $this->fail('sshmanager_fileTransferException attendue');
        } catch (\sshmanager_fileTransferException $exception) {
            $this->assertSame($message, $exception->getMessage());
            $this->assertSame('uploadFile', $exception->getLabel());
        }
        $this->assertSame(['[' . $this->host->getName() . '][uploadFile] ' . $message], $this->logMessages('sshmanager', 'warning'));
    }

    public function testReadAndDownloadFile(): void {
        $this->runCommand($this->host, 'printf "contenu reçu" > ' . escapeshellarg($this->remote));

        $this->assertSame('contenu reçu', \sshmanager::readFile($this->host->getId(), $this->remote));
        \sshmanager::downloadFile($this->host->getId(), $this->remote, $this->local);
        $this->assertSame('contenu reçu', file_get_contents($this->local));
    }

    public function testMissingRemoteFileIsATransferFailureAndTheConnectionStaysUsable(): void {
        $this->runCommand($this->host, 'printf "present" > ' . escapeshellarg($this->remote));

        foreach (['readFile', 'downloadFile'] as $operation) {
            try {
                if ($operation === 'readFile') {
                    \sshmanager::readFile($this->host->getId(), $this->remote . '-absent');
                } else {
                    \sshmanager::downloadFile($this->host->getId(), $this->remote . '-absent', $this->local);
                }
                $this->fail('sshmanager_fileTransferException attendue : ' . $operation);
            } catch (\sshmanager_fileTransferException $exception) {
                $this->assertSame($operation, $exception->getLabel());
                $this->assertStringContainsString($this->remote . '-absent', $exception->getMessage());
                $this->assertStringContainsString('(phpseclib: ', $exception->getMessage());
            }
        }
        $this->assertCount(2, $this->logMessages('sshmanager', 'warning'));
        $this->assertSame([], $this->logMessages('sshmanager', 'error'));
        $this->assertSame('present', \sshmanager::readFile($this->host->getId(), $this->remote));
        $this->assertCount(1, $this->logMessagesContaining('Opening SFTP connection', 'sshmanager', 'debug'));
    }
}
