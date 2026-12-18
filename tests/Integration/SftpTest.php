<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Caractérisation (v1.2.6, phpseclib 3) : envoi et réception de fichiers par SFTP.
 * Les échecs sont rendus par false ; phpseclib 4 (put() sans retour, exceptions) et le contrat changeront
 * ce comportement.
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
            \sshmanager::executeCmds($this->host->getId(), 'rm -f ' . escapeshellarg($this->remote));
        }
        if (isset($this->local)) {
            foreach (glob($this->local . '*') ?: [] as $file) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    public function testSendFileWritesRemoteFile(): void {
        file_put_contents($this->local, "contenu envoyé\n");

        $this->assertTrue(\sshmanager::sendFile($this->host->getId(), $this->local, $this->remote));
        $this->assertSame('contenu envoyé', \sshmanager::executeCmds($this->host->getId(), 'cat ' . escapeshellarg($this->remote)));
    }

    public function testSendFileResumesPartialUpload(): void {
        file_put_contents($this->local . '-debut', 'Hello');
        file_put_contents($this->local, 'Hello World');
        \sshmanager::sendFile($this->host->getId(), $this->local . '-debut', $this->remote);

        $this->assertTrue(\sshmanager::sendFile($this->host->getId(), $this->local, $this->remote, true));
        $this->assertSame('Hello World', \sshmanager::executeCmds($this->host->getId(), 'cat ' . escapeshellarg($this->remote)));
    }

    public function testSendFileWithMissingLocalFileFails(): void {
        $this->assertFalse(\sshmanager::sendFile($this->host->getId(), $this->local . '-absent', $this->remote));
        $this->assertSame(
            ['[' . $this->host->getName() . '] SFTP Local file not found :: ' . $this->local . '-absent'],
            $this->logMessages('sshmanager', 'error')
        );
    }

    public function testGetFileReturnsContentOrWritesLocalFile(): void {
        \sshmanager::executeCmds($this->host->getId(), 'printf "contenu reçu" > ' . escapeshellarg($this->remote));

        $this->assertSame('contenu reçu', \sshmanager::getFile($this->host->getId(), $this->remote));
        $this->assertTrue(\sshmanager::getFile($this->host->getId(), $this->remote, $this->local));
        $this->assertSame('contenu reçu', file_get_contents($this->local));
    }

    public function testGetFileWithMissingRemoteFileFailsSilently(): void {
        $this->assertFalse(\sshmanager::getFile($this->host->getId(), $this->remote . '-absent'));
        $this->assertFalse(\sshmanager::getFile($this->host->getId(), $this->remote . '-absent', $this->local));
        $this->assertSame([], $this->logMessages('sshmanager', 'error'));
    }
}
