<?php

declare(strict_types=1);

final class AuthServiceTest extends BaseTestCase
{
    public function testExistingUserCanLogin()
    {
        [$service, $user, $password] = $this->setupTest();
        $v = new Validator();
        $redirect = $service->tryLogin($user->login, $password, false, $v);
        $this->assertTrue($redirect);
        $this->assertEquals($_SESSION["user_id"], $user->id);
    }

    public function testLoginWithEmail()
    {
        [$service, $user, $password] = $this->setupTest();
        $v = new Validator();
        $redirect = $service->tryLogin($user->real_email, $password, false, $v);
        $this->assertTrue($redirect);
        $this->assertEquals($_SESSION["user_id"], $user->id);
    }

    public function testMissingUserCannotLogin()
    {
        [$service] = $this->setupTest();
        $v = new Validator();
        $redirect = $service->tryLogin("fakeLogin", "fakePassword", false, $v);
        $this->assertFalse($v->valid());
        $this->assertFalse($redirect);
        $this->assertFalse(isset($_SESSION["user_id"]));
    }

    public function testWrongPasswordWithLogin()
    {
        [$service, $user] = $this->setupTest();
        $v = new Validator();
        $this->assertFalse($service->tryLogin($user->login, "wrongPassword", false, $v));
        $this->assertEquals("Mauvais mot de passe", $v->error_msg);
        $this->assertFalse(isset($_SESSION["user_id"]));
    }

    public function testSharedEmailLogsInMatchingUser()
    {
        [$service, $jon, $jonPassword] = $this->setupTest();
        [$anna, $annaPassword] = SeedingService::createTestUser("Anna", "Smith", $this->db->em());
        $this->assertEquals($jon->real_email, $anna->real_email);

        $v = new Validator();
        $this->assertTrue($service->tryLogin($anna->real_email, $annaPassword, false, $v));
        $this->assertEquals($anna->id, $_SESSION["user_id"]);

        $_SESSION = [];
        $v = new Validator();
        $this->assertTrue($service->tryLogin($jon->real_email, $jonPassword, false, $v));
        $this->assertEquals($jon->id, $_SESSION["user_id"]);
    }

    public function testSharedEmailWrongPassword()
    {
        [$service, $jon] = $this->setupTest();
        SeedingService::createTestUser("Anna", "Smith", $this->db->em());
        $v = new Validator();
        $this->assertFalse($service->tryLogin($jon->real_email, "wrongPassword", false, $v));
        $this->assertStringContainsString("identifiant", $v->error_msg);
        $this->assertFalse(isset($_SESSION["user_id"]));
    }

    public function testSharedEmailSamePasswordIsRejected()
    {
        [$service, $jon, $password] = $this->setupTest();
        SeedingService::createTestUser("Anna", "Smith", $this->db->em(), password: $password);
        $v = new Validator();
        $this->assertFalse($service->tryLogin($jon->real_email, $password, false, $v));
        $this->assertStringContainsString("identifiant", $v->error_msg);
        $this->assertFalse(isset($_SESSION["user_id"]));
    }

    public function testSharedEmailIgnoresInactiveAccounts()
    {
        [$service, $jon, $password] = $this->setupTest();
        [$anna] = SeedingService::createTestUser("Anna", "Smith", $this->db->em(), password: $password);
        $anna->status = UserStatus::DEACTIVATED;
        $this->db->em()->flush();

        $v = new Validator();
        $this->assertTrue($service->tryLogin($jon->real_email, $password, false, $v));
        $this->assertEquals($jon->id, $_SESSION["user_id"]);
    }

    public function testLogoutWorks()
    {
        [$service, $user, $password] = $this->setupTest();
        $service->tryLogin($user->login, $password);
        $this->assertEquals($_SESSION["user_id"], $user->id);
        $service->logout();
        $this->assertFalse(isset($_SESSION["user_id"]));
    }

    /** @return array{AuthService, User, string} */
    public function setupTest()
    {
        [$u, $pw] = SeedingService::createTestUser("Jon", "Doe", $this->db->em());
        return [new AuthService($this->db->em()), $u, $pw];
    }
}
