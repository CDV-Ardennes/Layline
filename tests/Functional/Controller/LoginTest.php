<?php
declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Domain\Model\User;
use App\Domain\Repository\UserRepository;
use App\Tests\Double\TestUsers;
use App\Tests\Support\FakeOidcProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LoginTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private FakeOidcProvider $coupee;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // One kernel for the whole test, so that the requests run in the transaction of the test.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->coupee = FakeOidcProvider::replace(self::getContainer());
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function testTheLoginPageSendsTheVisitorToCoupee(): void
    {
        $this->client->request('GET', '/login');
        self::assertResponseRedirects('/oidc/start');
        $this->client->followRedirect();

        $query = $this->coupee->authorizationQuery($this->client);
        self::assertSame('code', $query['response_type']);
        self::assertSame('layline', $query['client_id']);
        self::assertSame('http://localhost/oidc/check', $query['redirect_uri']);
        self::assertSame('openid email profile', $query['scope']);
        self::assertSame('S256', $query['code_challenge_method']);
        self::assertNotEmpty($query['state']);
        self::assertNotEmpty($query['nonce']);
    }

    public function testAFirstLoginCreatesTheUserFromTheClaimsOfCoupee(): void
    {
        $this->coupee->logIn($this->client, 'john@example.com', ['sub' => 'sub-john']);

        self::assertResponseRedirects('/');
        $user = $this->users()->findBySubject('sub-john');
        self::assertNotNull($user);
        self::assertSame('john@example.com', $user->email->value);
        self::assertSame('sub-john', $this->authenticatedUser()?->getUserIdentifier());

        $this->client->followRedirect();
        self::assertSelectorTextSame('.band__user', 'john@example.com');
        self::assertSelectorTextSame('.band__logout', 'Se déconnecter');
    }

    public function testALaterLoginFindsTheSameUserAndRefreshesTheEmail(): void
    {
        $john = TestUsers::create('john');
        $this->users()->save($john);

        $this->coupee->logIn($this->client, 'john@club.example', ['sub' => 'sub-john']);

        self::assertResponseRedirects('/');
        $user = $this->users()->findBySubject('sub-john');
        self::assertSame((string) $john->id, (string) $user?->id);
        self::assertSame('john@club.example', $user?->email->value);
        self::assertSame(1, $this->em->getRepository(User::class)->count());
    }

    public function testTheNameOfCoupeeIsStoredAtTheFirstLogin(): void
    {
        $this->coupee->logIn($this->client, 'john@example.com', ['sub' => 'sub-john', 'name' => 'John Doe']);

        self::assertSame('John Doe', $this->users()->findBySubject('sub-john')?->name);
    }

    public function testALaterLoginRefreshesTheName(): void
    {
        $this->users()->save(TestUsers::create('john', 'John Doe'));

        $this->coupee->logIn($this->client, 'john@example.com', ['sub' => 'sub-john', 'name' => 'John R. Doe']);

        self::assertSame('John R. Doe', $this->users()->findBySubject('sub-john')?->name);
    }

    public function testAnAccountWithoutNameHasNone(): void
    {
        $john = TestUsers::create('john', 'John Doe');
        $this->users()->save($john);

        $this->coupee->logIn($this->client, 'john@example.com', ['sub' => 'sub-john']);

        self::assertNull($this->users()->findBySubject('sub-john')?->name);
    }

    public function testTheLoginComesBackToThePageOfTheQuestion(): void
    {
        $this->client->request('GET', '/login?_target_path=/conversations/01a27ba3-7046-7c44-9756-a052f0658bba');

        $this->coupee->logIn($this->client, 'john@example.com');

        self::assertResponseRedirects('http://localhost/conversations/01a27ba3-7046-7c44-9756-a052f0658bba');
    }

    public function testTheLoginNeverSendsToAnotherSite(): void
    {
        $this->client->request('GET', '/login?_target_path=//evil.example/');

        $this->coupee->logIn($this->client, 'john@example.com');

        self::assertResponseRedirects('/');
    }

    public function testItRefusesAnEmailThatCoupeeHasNotVerified(): void
    {
        $this->coupee->logIn($this->client, 'john@example.com', ['email_verified' => false]);

        $this->assertLoginFailed('Votre adresse e-mail n’est pas encore vérifiée dans Coupée. Vérifiez-la, puis réessayez.');
        self::assertSame(0, $this->em->getRepository(User::class)->count());
    }

    public function testItRefusesACallbackWithAnotherState(): void
    {
        $this->client->request('GET', '/login');
        $this->client->followRedirect();

        $this->client->request('GET', '/oidc/check', ['state' => 'another', 'code' => 'code']);

        $this->assertLoginFailed('La connexion avec Coupée n’a pas abouti. Réessayez.');
    }

    public function testItShowsAGenericMessageWhenCoupeeReturnsAnError(): void
    {
        $this->client->request('GET', '/login');
        $this->client->followRedirect();
        $state = $this->coupee->authorizationQuery($this->client)['state'];

        $this->client->request('GET', '/oidc/check', ['state' => $state, 'error' => 'access_denied', 'error_description' => 'Refused']);

        $this->assertLoginFailed('La connexion avec Coupée n’a pas abouti. Réessayez.');
    }

    public function testALoggedInUserIsSentToTheHomeFromTheLoginPage(): void
    {
        $john = TestUsers::create();
        $this->users()->save($john);
        $this->client->loginUser($john);

        $this->client->request('GET', '/login');

        self::assertResponseRedirects('/');
    }

    public function testAUserLogsOutOfLaylineAndOfCoupee(): void
    {
        $this->coupee->logIn($this->client, 'john@example.com');
        $this->client->followRedirect();

        $this->client->submitForm('Se déconnecter');

        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith(FakeOidcProvider::ISSUER.'/protocol/openid-connect/logout?', $location);
        parse_str((string) parse_url($location, \PHP_URL_QUERY), $query);
        self::assertSame('http://localhost/', $query['post_logout_redirect_uri']);
        self::assertNotEmpty($query['id_token_hint']);
        self::assertNull($this->authenticatedUser());

        $this->client->request('GET', '/');
        self::assertSelectorTextSame('.band__login', 'Se connecter');
    }

    private function assertLoginFailed(string $message): void
    {
        self::assertResponseRedirects('/connexion/echec');
        $this->client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Connexion impossible');
        self::assertSelectorTextContains('.notice', $message);
        self::assertSelectorExists('.notice a[href="/login"]');
        self::assertNull($this->authenticatedUser());
    }

    private function authenticatedUser(): ?User
    {
        $user = self::getContainer()->get('security.token_storage')->getToken()?->getUser();

        return $user instanceof User ? $user : null;
    }

    private function users(): UserRepository
    {
        return self::getContainer()->get(UserRepository::class);
    }
}
