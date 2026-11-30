<?php
declare(strict_types=1);

namespace Cis\Web;

use Cis\Core\Database;
use Cis\Core\Nodes;
use Cis\Enrolment\EnrolmentProcessor;
use Cis\Enrolment\PacketCrypto;
use Cis\Ledger\NodeKeys;
use Cis\Seed\Geography;

final class EnrolmentController
{
    private const ROLES = ['REGISTRAR', 'ADMIN'];

    public function session(): void
    {
        $u = Auth::user();
        $u = $u !== null && $u['role'] !== 'CITIZEN' && ($u['level'] ?? 0) >= 3 ? $u : null;
        Router::json(['signed_in' => $u !== null, 'user' => $u ? ['name' => $u['name'], 'node' => $u['node'], 'role' => $u['role']] : null, 'csrf' => Session::csrf()]);
    }

    /** Public: what an offline kit needs to cache. Contains only public keys and place names. */
    public function config(): void
    {
        $jwks = NodeKeys::encryptionJwks();
        $nodes = [];
        foreach (Nodes::TERRITORIES as $node) {
            $nodes[] = ['id' => $node, 'label' => Nodes::label($node), 'lgas' => Geography::TERRITORIES[$node]['lgas'], 'jwk' => $jwks[$node] ?? null];
        }
        Router::json(['version' => 1, 'nodes' => $nodes, 'states' => EnrolmentProcessor::STATES,
            'religions' => EnrolmentProcessor::RELIGIONS, 'income_brackets' => EnrolmentProcessor::INCOME]);
    }

    /** Kit upload. Idempotent: sending the same packet twice stores it once. */
    public function receive(): void
    {
        $user = Auth::require(self::ROLES);
        Session::checkCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        $body = file_get_contents('php://input', false, null, 0, 64_000) ?: '';
        try {
            $envelope = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
            PacketCrypto::assertShape($envelope);
        } catch (\Throwable) {
            throw new HttpError(400, 'Malformed enrolment packet.');
        }
        $scope = Auth::scope($user);
        if ($scope !== null && $envelope['node'] !== $scope) {
            throw new HttpError(403, 'You can only upload enrolments for your own territory.');
        }
        try {
            PacketCrypto::open($envelope); // proves it is genuine; the plaintext is not stored
        } catch (\Throwable) {
            throw new HttpError(400, 'This packet cannot be opened by the node it is addressed to.');
        }
        $reference = PacketCrypto::reference($envelope);
        $stmt = Database::node($envelope['node'])->prepare(
            'INSERT INTO enrolment_packets (id, kit_id, captured_at, payload_enc, payload_hash, reference, operator)
             VALUES (?, ?, ?, ?, ?, ?, ?) ON CONFLICT (id) DO NOTHING'
        );
        $stmt->bindValue(1, $envelope['id']);
        $stmt->bindValue(2, $envelope['kit_id']);
        $stmt->bindValue(3, $envelope['captured_at']);
        $stmt->bindValue(4, json_encode($envelope), \PDO::PARAM_LOB);
        $stmt->bindValue(5, hash('sha256', $envelope['ct']));
        $stmt->bindValue(6, $reference);
        $stmt->bindValue(7, $user['username']);
        $stmt->execute();
        Router::json(['status' => $stmt->rowCount() ? 'received' : 'already received', 'reference' => $reference], $stmt->rowCount() ? 201 : 200);
    }

    public function list(): void
    {
        $user = Auth::require(self::ROLES);
        $scope = Auth::scope($user);
        $rows = [];
        foreach ($scope ? [$scope] : Nodes::TERRITORIES as $node) {
            foreach (Database::node($node)->query('SELECT reference, kit_id, operator, captured_at, received_at, status, provisional_nin, notes
                                                   FROM enrolment_packets ORDER BY received_at DESC LIMIT 50') as $r) {
                $rows[] = $r + ['node' => $node];
            }
        }
        usort($rows, fn ($a, $b) => strcmp($b['received_at'], $a['received_at']));
        echo View::render('registrar/enrolments', ['rows' => $rows], 'Offline enrolments');
    }

    public function process(): void
    {
        $user = Auth::require(self::ROLES);
        Session::checkCsrf($_POST['csrf'] ?? null);
        $total = ['ACCEPTED' => 0, 'PROVISIONAL' => 0, 'DUPLICATE' => 0, 'REJECTED' => 0];
        foreach (Auth::scope($user) ? [Auth::scope($user)] : Nodes::TERRITORIES as $node) {
            foreach ((new EnrolmentProcessor($user['username']))->run($node) as $k => $v) {
                $total[$k] += $v;
            }
        }
        $n = fn (int $count, string $one, string $many) => $count . ' ' . ($count === 1 ? $one : $many);
        Session::flash(sprintf('Processed: %s issued, %s issued as provisional for review, %s already registered, %s rejected.',
            $n($total['ACCEPTED'], 'NIN', 'NINs'), $n($total['PROVISIONAL'], 'NIN', 'NINs'),
            $n($total['DUPLICATE'], 'person', 'people'), $n($total['REJECTED'], 'packet', 'packets')));
        Router::redirect('/registrar/enrolments');
    }
}
