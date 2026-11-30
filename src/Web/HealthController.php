<?php
declare(strict_types=1);

namespace Cis\Web;

use Cis\Credential\IdCredential;
use Cis\Health\HealthRecords;

final class HealthController
{
    private const ROLES = ['DOCTOR'];

    public function search(): void
    {
        Auth::require(self::ROLES);
        echo View::render('health/search', ['error' => null, 'old' => []], 'Patients');
    }

    public function open(): void
    {
        $user = Auth::require(self::ROLES);
        Session::checkCsrf($_POST['csrf'] ?? null);
        $nin = preg_replace('/\D/', '', (string) ($_POST['nin'] ?? '')) ?? '';
        $token = trim((string) ($_POST['id_token'] ?? ''));
        try {
            if ($token !== '') {
                $nin = IdCredential::verify($token)['sub'];
            }
            $_SESSION['patient'] = (new HealthRecords($user))->open($nin, (string) ($_POST['mode'] ?? ''), (string) ($_POST['reason'] ?? ''));
            Router::redirect('/health/patient');
        } catch (\InvalidArgumentException $e) {
            http_response_code(400);
            echo View::render('health/search', ['error' => $e->getMessage(), 'old' => $_POST], 'Patients');
        }
    }

    public function patient(): void
    {
        $user = Auth::require(self::ROLES);
        $grant = $_SESSION['patient'] ?? null;
        if (!HealthRecords::grantValid($grant)) {
            unset($_SESSION['patient']);
            Session::flash('Open the patient\'s record again: access lasts ' . HealthRecords::GRANT_MINUTES . ' minutes.');
            Router::redirect('/health');
        }
        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Session::checkCsrf($_POST['csrf'] ?? null);
            try {
                (new HealthRecords($user))->addEncounter($grant, (string) ($_POST['type'] ?? ''), (string) ($_POST['complaint'] ?? ''),
                    (string) ($_POST['diagnosis'] ?? ''), (string) ($_POST['treatment'] ?? ''), (string) ($_POST['allergy'] ?? ''));
                Session::flash('Visit recorded.');
                Router::redirect('/health/patient');
            } catch (\InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }
        echo View::render('health/patient', ['grant' => $grant, 'record' => (new HealthRecords($user))->view($grant), 'error' => $error], 'Patient');
    }

    public function close(): void
    {
        Auth::require(self::ROLES);
        Session::checkCsrf($_POST['csrf'] ?? null);
        unset($_SESSION['patient']);
        Router::redirect('/health');
    }
}
