<?php

namespace Tests\Attribute;

use ByJG\AnyDataset\Db\DatabaseExecutor;
use ByJG\AnyDataset\Db\Factory;
use ByJG\Authenticate\Service\UsersService;
use ByJG\Config\Config;
use ByJG\Config\Definition;
use ByJG\Config\Environment;
use ByJG\Gluo\Attribute\RequireAuthenticated;
use ByJG\Gluo\Attribute\RequireRole;
use ByJG\Gluo\Util\JwtContext;
use ByJG\RestServer\Exception\Error401Exception;
use ByJG\RestServer\HttpRequest;
use ByJG\RestServer\HttpResponse;
use ByJG\RestServer\Middleware\JwtMiddleware;
use Override;
use PHPUnit\Framework\TestCase;

/**
 * JWT_VERIFY_TOKEN_HASH: a token is accepted only if it is the last one issued to its user
 */
class TokenHashTest extends TestCase
{
    public static function dbFile(): string
    {
        return sys_get_temp_dir() . '/gluo-core-tokenhash.db';
    }

    private string $userId;

    #[Override]
    protected function setUp(): void
    {
        JwtContext::reset();
        @unlink(self::dbFile());
        $executor = DatabaseExecutor::using(Factory::getDbInstance('sqlite://' . self::dbFile()));
        $executor->execute('create table users (userid integer primary key autoincrement, name varchar(45), email varchar(200),
            username varchar(20), password varchar(255), created_at datetime, updated_at datetime, deleted_at datetime, role varchar(20))');
        $executor->execute('create table users_property (id integer primary key autoincrement, userid integer, name varchar(45), value varchar(45))');

        $this->initializeConfig('tokenhash');
        $this->userId = (string)Config::get(UsersService::class)->addUser('User 1', 'user1', 'user1@example.com', 'Pwd!12345678', 'admin')->getUserid();
    }

    #[Override]
    protected function tearDown(): void
    {
        Config::reset();
        JwtContext::reset();
        @unlink(self::dbFile());
    }

    private function initializeConfig(string $env): void
    {
        Config::reset();
        Config::initialize(
            (new Definition())
                ->withBaseDir(__DIR__ . '/../Fixture/config')
                ->addEnvironment(new Environment($env)),
            $env
        );
    }

    /**
     * A request as JwtMiddleware leaves it after validating the token
     */
    private function request(string $token): HttpRequest
    {
        return new HttpRequest([], [], ['HTTP_AUTHORIZATION' => "Bearer $token"], [], [], [
            JwtMiddleware::JWT_PARAM_PARSE_STATUS => JwtMiddleware::JWT_SUCCESS,
            'jwt.data' => ['userid' => $this->userId, 'role' => 'admin'],
        ]);
    }

    private function login(): string
    {
        return (string)JwtContext::createUserMetadata('user1')?->token;
    }

    public function testAcceptsTheLastToken(): void
    {
        $token = $this->login();

        (new RequireAuthenticated())->processBefore(new HttpResponse(), $this->request($token));
        (new RequireRole('admin'))->processBefore(new HttpResponse(), $this->request($token));

        $this->assertSame($this->userId, JwtContext::getUserId());
    }

    public function testRequireAuthenticatedRejectsATokenReplacedByANewLogin(): void
    {
        $old = $this->login();
        $this->login();

        $this->expectException(Error401Exception::class);
        $this->expectExceptionMessage('Token has been revoked');
        (new RequireAuthenticated())->processBefore(new HttpResponse(), $this->request($old));
    }

    public function testRequireRoleRejectsATokenReplacedByANewLogin(): void
    {
        $old = $this->login();
        $this->login();

        $this->expectException(Error401Exception::class);
        $this->expectExceptionMessage('Token has been revoked');
        (new RequireRole('admin'))->processBefore(new HttpResponse(), $this->request($old));
    }

    public function testRejectsATokenWhoseHashWasCleared(): void
    {
        $token = $this->login();

        // Revoking a token: clear the user's TOKEN_HASH property
        $usersService = Config::get(UsersService::class);
        $user = $usersService->getById($this->userId);
        $user->set(JwtContext::TOKEN_HASH_PROPERTY, null);
        $usersService->save($user);

        $this->expectException(Error401Exception::class);
        $this->expectExceptionMessage('Token has been revoked');
        (new RequireAuthenticated())->processBefore(new HttpResponse(), $this->request($token));
    }

    public function testWithoutTheKeyAnyValidTokenIsAccepted(): void
    {
        // The "http" fixture environment has no JWT_VERIFY_TOKEN_HASH (and no UsersService)
        $this->initializeConfig('http');

        (new RequireAuthenticated())->processBefore(new HttpResponse(), $this->request('not-the-last-token'));

        $this->assertSame($this->userId, JwtContext::getUserId());
    }
}
