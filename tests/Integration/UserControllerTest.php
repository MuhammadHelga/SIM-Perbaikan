<?php

declare(strict_types=1);

namespace Tests\Integration;

use Tests\Support\DatabaseTestCase;
use userController;

final class UserControllerTest extends DatabaseTestCase
{
    public function testIsLastAdminDetectsDemotionAndDeletion(): void
    {
        $controller = new userController($this->conn);

        // Pastikan hanya akun admin seed yang tersisa sebagai admin pada transaksi ini.
        $result = $this->conn->query("SELECT id FROM users WHERE username = 'admin' LIMIT 1");
        $seedAdmin = $result->fetch_assoc();
        self::assertNotNull($seedAdmin);
        $seedAdminId = (int) $seedAdmin['id'];

        $stmt = $this->conn->prepare("UPDATE users SET role = 'teknisi' WHERE role = 'admin' AND id <> ?");
        $stmt->bind_param('i', $seedAdminId);
        $stmt->execute();

        self::assertSame(1, $controller->countAdmins());
        self::assertTrue($controller->isLastAdmin($seedAdminId));
        self::assertTrue($controller->isLastAdmin($seedAdminId, 'teknisi'));
        self::assertTrue($controller->isLastAdmin($seedAdminId, 'kabag'));
        self::assertFalse($controller->isLastAdmin($seedAdminId, 'admin'));

        $teknisiId = $this->createUser('teknisi');
        self::assertFalse($controller->isLastAdmin($teknisiId));
        self::assertFalse($controller->isLastAdmin($teknisiId, 'kabag'));
        self::assertFalse($controller->isLastAdmin(999999));

        // Setelah ada admin kedua, admin seed boleh diturunkan.
        $secondAdminId = $this->createUser('admin');
        self::assertSame(2, $controller->countAdmins());
        self::assertFalse($controller->isLastAdmin($seedAdminId, 'teknisi'));
        self::assertFalse($controller->isLastAdmin($secondAdminId, 'teknisi'));
    }
}
