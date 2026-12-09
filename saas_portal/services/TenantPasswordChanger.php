<?php
declare(strict_types=1);

final class TenantPasswordChanger
{
    public function change(
        PDO $db,
        string $adminId,
        string $companyId,
        string $currentPassword,
        string $newPassword,
        string $currentSessionId
    ): void {
        $length = function_exists('mb_strlen')
            ? mb_strlen($newPassword, 'UTF-8')
            : preg_match_all('/./us', $newPassword);

        if ($newPassword === '' || $length === false || $length < 12 || strlen($newPassword) > 72) {
            throw new InvalidArgumentException('Det nye passordet må være minst 12 tegn og maksimalt 72 byte.');
        }
        if ($currentPassword === '') {
            throw new InvalidArgumentException('Skriv inn det nåværende passordet.');
        }
        if ($currentPassword === $newPassword) {
            throw new InvalidArgumentException('Det nye passordet må være forskjellig fra det nåværende.');
        }

        $db->beginTransaction();
        try {
            $query = $db->prepare(
                'SELECT password_hash FROM tenant_admins
                 WHERE id = ? AND company_id = ? AND is_active = 1'
            );
            $query->execute([$adminId, $companyId]);
            $storedHash = $query->fetchColumn();

            if (!is_string($storedHash) || $storedHash === '' || !password_verify($currentPassword, $storedHash)) {
                throw new DomainException('Nåværende passord er feil.');
            }

            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
            if ($newHash === false) {
                throw new RuntimeException('Passordet kunne ikke lagres. Prøv igjen.');
            }

            $update = $db->prepare(
                'UPDATE tenant_admins
                 SET password_hash = ?
                 WHERE id = ? AND company_id = ? AND is_active = 1 AND password_hash = ?'
            );
            $update->execute([$newHash, $adminId, $companyId, $storedHash]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Kontoen ble endret samtidig. Last siden på nytt og prøv igjen.');
            }

            $revoke = $db->prepare(
                'UPDATE tenant_admin_sessions
                 SET is_active = 0, logout_at = CURRENT_TIMESTAMP
                 WHERE tenant_admin_id = ? AND session_id <> ? AND is_active = 1'
            );
            $revoke->execute([$adminId, $currentSessionId]);

            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }
}
