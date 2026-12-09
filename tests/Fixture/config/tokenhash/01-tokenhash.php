<?php

// A Gluo security configuration with the token-hash check on, the users in a SQLite file that
// Tests\Attribute\TokenHashTest creates

use ByJG\AnyDataset\Db\DatabaseExecutor;
use ByJG\AnyDataset\Db\Factory;
use ByJG\Authenticate\Model\UserModel;
use ByJG\Authenticate\Model\UserPropertiesModel;
use ByJG\Authenticate\Repository\UserPropertiesRepository;
use ByJG\Authenticate\Repository\UsersRepository;
use ByJG\Authenticate\Service\UsersService;
use ByJG\Config\DependencyInjection as DI;
use ByJG\Gluo\Util\JwtContext;
use ByJG\JwtWrapper\JwtHashHmacSecret;
use ByJG\JwtWrapper\JwtWrapper;
use Tests\Attribute\TokenHashTest;

$executor = DatabaseExecutor::using(Factory::getDbInstance('sqlite://' . TokenHashTest::dbFile()));

return [
    JwtContext::VERIFY_TOKEN_HASH => true,

    JwtWrapper::class => DI::bind(JwtWrapper::class)
        ->withConstructorArgs(['localhost', new JwtHashHmacSecret(base64_encode(str_repeat('k', 64)))])
        ->toSingleton(),

    UsersService::class => DI::bind(UsersService::class)
        ->withConstructorArgs([
            new UsersRepository($executor, UserModel::class),
            new UserPropertiesRepository($executor, UserPropertiesModel::class),
        ])
        ->toSingleton(),
];
