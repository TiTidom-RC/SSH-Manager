<?php

namespace SshManager\Tests\Integration;

use SshManager\Tests\Support\HostFactory;
use SshManager\Tests\Support\SshManagerTestCase;
use SshManager\Tests\Support\SshTestEnv;

/**
 * Délai dépassé pendant une commande : résultat « délai dépassé » avec la sortie reçue, au bout du délai
 * (la connexion est fermée tout de suite, sans attendre la fermeture du canal), et la commande suivante ouvre
 * une nouvelle connexion. Avec « Arrêt forcé au timeout » coché sur l'équipement, un signal TERM est envoyé avant la fermeture sur le
 * canal de la commande : le serveur arrête tout son groupe de processus sur l'hôte. Sans elle (par défaut), la commande
 * continue.
 */
final class TimeoutTest extends SshManagerTestCase {
    private const TIMEOUT = 2;

    private \sshmanager $host;

    protected function setUp(): void {
        parent::setUp();
        $this->requireSshTarget();
        $this->host = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_PASS'), SshTestEnv::get('SSH_TEST_PASSWORD_PASS'), [
            \sshmanager::CONFIG_COMMAND_TIMEOUT => (string) self::TIMEOUT,
            \sshmanager::CONFIG_STOP_ON_TIMEOUT => '1',
        ]);
        \sshmanager::checkConnection($this->host->getId());
    }

    protected function tearDown(): void {
        if (isset($this->host)) {
            // Commandes abandonnées encore en cours sur ssh-test.
            $this->runCommand($this->host, 'pkill -u "$(id -un)" -x sleep; true');
        }
        parent::tearDown();
    }

    public function testEndlessCommandTimesOutAfterTheHostDelayAndTheBatchContinues(): void {
        $start = microtime(true);
        $results = \sshmanager::executeCmds($this->host->getId(), [
            'attente' => 'echo debut; sleep 600',
            'apres' => 'echo apres',
        ]);
        $elapsed = microtime(true) - $start;

        $this->assertSame(\sshmanager_commandStatus::TimedOut, $results['attente']->status);
        $this->assertSame('debut', $results['attente']->output);
        $this->assertNull($results['attente']->exitStatus);
        $this->assertSame('apres', $results['apres']->output);
        $this->assertGreaterThan(self::TIMEOUT, $elapsed);
        $this->assertLessThan(self::TIMEOUT + 2.0, $elapsed);
        $this->assertSame(
            ['[' . $this->host->getName() . '][attente] Timeout of ' . self::TIMEOUT . ' s exceeded, TERM signal sent to the command'],
            $this->logMessages('sshmanager', 'warning')
        );
        // Résultat sans code de retour : « exit » absent ; sortie écrite après « : ».
        $result = $this->logMessagesContaining('[attente] Result (timedOut, ', 'sshmanager', 'debug');
        $this->assertCount(1, $result);
        $this->assertMatchesRegularExpression('/Result \(timedOut, [0-9.]+ s\): debut$/', $result[0]);
    }

    /**
     * Commande sans sortie : pas de « : » en fin de ligne du résultat.
     */
    public function testResultLineWithoutOutputEndsWithTheSummary(): void {
        $this->runCommand($this->host, 'true');

        $result = $this->logMessagesContaining('Result (completed, exit 0, ', 'sshmanager', 'debug');
        $this->assertCount(1, $result);
        $this->assertMatchesRegularExpression('/Result \(completed, exit 0, [0-9.]+ s\)$/', $result[0]);
    }

    public function testCallDelayReplacesTheHostDelay(): void {
        $start = microtime(true);
        $result = $this->runCommand($this->host, 'sleep 600', timeout: 1);
        $elapsed = microtime(true) - $start;

        $this->assertSame(\sshmanager_commandStatus::TimedOut, $result->status);
        $this->assertGreaterThan(1.0, $elapsed);
        $this->assertLessThan(self::TIMEOUT, $elapsed);
    }

    public function testCommandEndingBeforeTheDelayKeepsItsOutput(): void {
        $result = $this->runCommand($this->host, 'sshm-sleep 1', timeout: 5);

        $this->assertTrue($result->isSuccess());
        $this->assertSame('fin', $result->output);
        $this->assertGreaterThan(0.9, $result->duration);
        $this->assertSame([], $this->logMessagesContaining('TERM signal'), 'aucun signal sans délai dépassé');
    }

    /**
     * Processus encore présents sur l'hôte dont la ligne de commande contient le motif, après au plus 2 s d'attente
     * (le signal est traité par le serveur juste après la fermeture de la connexion). Le premier caractère est mis
     * entre crochets (« [s]leep 712 ») : l'expression trouve toujours le processus cherché, mais plus le shell de
     * cette vérification, dont la ligne de commande contient le motif écrit avec ses crochets.
     */
    private function remainingProcesses(\sshmanager $host, string $pattern): string {
        $quoted = escapeshellarg('[' . $pattern[0] . ']' . substr($pattern, 1));
        return $this->runCommand($host, "for i in 1 2 3 4 5 6 7 8 9 10; do pgrep -f $quoted > /dev/null || exit 0; sleep 0.2; done; pgrep -af $quoted")->output;
    }

    public function testTimedOutCommandIsStoppedOnTheHost(): void {
        $duration = random_int(700, 799);

        $result = $this->runCommand($this->host, "sleep $duration; echo fin", timeout: 1);
        $this->assertSame(\sshmanager_commandStatus::TimedOut, $result->status);
        $this->assertTrue($result->stopped);

        $this->assertSame('', $this->remainingProcesses($this->host, "sleep $duration"));
    }

    public function testWholeProcessGroupOfTheCommandIsStopped(): void {
        $first = random_int(800, 849);
        $second = random_int(850, 899);

        $result = $this->runCommand($this->host, "sleep $first & sleep $second; echo fin", timeout: 1);

        $this->assertSame(\sshmanager_commandStatus::TimedOut, $result->status);
        $this->assertSame('', $this->remainingProcesses($this->host, "sleep $first"), 'enfant en arrière-plan');
        $this->assertSame('', $this->remainingProcesses($this->host, "sleep $second"), 'enfant attendu par le shell');
    }

    public function testLoopWritingAFileStopsAfterTheDelay(): void {
        $file = '/tmp/sshm-loop-' . bin2hex(random_bytes(4));

        $result = $this->runCommand($this->host, "while true; do echo x >> $file; sleep 0.1; done", timeout: 1);
        $this->assertSame(\sshmanager_commandStatus::TimedOut, $result->status);
        $size = $this->runCommand($this->host, "sleep 0.5; wc -c < $file; sleep 1; wc -c < $file; rm -f $file")->output;

        [$before, $after] = explode("\n", $size);
        $this->assertSame(trim($before), trim($after), 'le fichier ne grossit plus');
    }

    public function testCommandRunWithSudoIsStoppedToo(): void {
        $duration = random_int(900, 999);
        $sudoHost = HostFactory::passwordHost(SshTestEnv::get('SSH_TEST_USER_SUDO'), SshTestEnv::get('SSH_TEST_PASSWORD_SUDO'), [\sshmanager::CONFIG_STOP_ON_TIMEOUT => '1']);

        // sudo tourne en root, mais garde l'utilisateur comme utilisateur réel et relaie le signal à sa commande.
        $result = \sshmanager::executeCmds($sudoHost->getId(), ['sudo' => "echo #password# | sudo -S -p '' sleep $duration"], timeout: 1, placeholders: true)['sudo'];

        $this->assertSame(\sshmanager_commandStatus::TimedOut, $result->status);
        $this->assertSame('', $this->remainingProcesses($sudoHost, "sleep $duration"));
    }

    public function testCommandIsLeftRunningWithoutTheOption(): void {
        $this->host->setConfiguration(\sshmanager::CONFIG_STOP_ON_TIMEOUT, '');
        $file = '/tmp/sshm-left-' . bin2hex(random_bytes(4));

        // Commande qui écrit encore sur sa sortie après la fermeture de la connexion, comme une mise à jour du système
        $result = $this->runCommand($this->host, "trap '' PIPE; for i in 1 2 3 4 5 6; do echo \$i; sleep 0.5; done; echo fin > $file", timeout: 1);

        $this->assertSame(\sshmanager_commandStatus::TimedOut, $result->status);
        $this->assertFalse($result->stopped);
        $this->assertSame(
            ['[' . $this->host->getName() . '][commande] Timeout of 1 s exceeded, command left running'],
            $this->logMessages('sshmanager', 'warning')
        );
        $this->assertSame('fin', $this->runCommand($this->host, "sleep 3; cat $file; rm -f $file", timeout: 6)->output);
    }

    /**
     * Message affiché par Jeedom : dit si la commande a été arrêtée ou si elle continue.
     */
    public function testMessageTellsWhetherTheCommandContinues(): void {
        $cmd = new \sshmanagerCmd();
        $cmd->setName('attente');
        $cmd->setEqLogic_id($this->host->getId());
        $cmd->setType('action');
        $cmd->setSubType('other');
        $cmd->setConfiguration('ssh-command', 'sleep 600');
        $cmd->save();
        $messages = [];

        foreach (['1', '0'] as $stop) {
            $this->host->setConfiguration(\sshmanager::CONFIG_STOP_ON_TIMEOUT, $stop);
            try {
                $cmd->execute();
            } catch (\Exception $e) {
                $messages[] = $e->getMessage();
            }
        }

        $this->assertSame([
            'Timeout dépassé : la commande SSH a été arrêtée',
            "Timeout dépassé : la commande SSH continue sur l'équipement distant",
        ], $messages);
    }
}
