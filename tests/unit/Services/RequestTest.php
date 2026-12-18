<?php

use OCA\DataRequest\AuditLog\Operation;
use OCA\DataRequest\Exceptions\HintedRuntime;
use OCA\DataRequest\Services\Request;
use OCP\Defaults;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use OCP\Mail\IEMailTemplate;
use OCP\Mail\IMailer;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * SPDX-FileCopyrightText: 2018 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

class RequestTest extends \Test\TestCase {
	/** @var IGroupManager|PHPUnit_Framework_MockObject_MockObject */
	protected $groupManager;
	/** @var IMailer|PHPUnit_Framework_MockObject_MockObject */
	protected $mailer;
	/** @var IFactory|PHPUnit_Framework_MockObject_MockObject */
	protected $l10nFactory;
	/** @var IConfig|PHPUnit_Framework_MockObject_MockObject */
	protected $config;
	/** @var IUserSession|PHPUnit_Framework_MockObject_MockObject */
	protected $session;
	/** @var IL10N|PHPUnit_Framework_MockObject_MockObject */
	protected $l;
	protected Request $service;
	/** @var IUser|PHPUnit_Framework_MockObject_MockObject */
	protected $user;
	/** @var Defaults|PHPUnit_Framework_MockObject_MockObject */
	protected $defaults;
	/** @var IEventDispatcher|PHPUnit_Framework_MockObject_MockObject */
	protected $eventDispatcher;

	protected function setUp(): void {
		parent::setUp();

		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->mailer = $this->createMock(IMailer::class);
		$this->l10nFactory = $this->createMock(IFactory::class);
		$this->config = $this->createMock(IConfig::class);

		$this->user = $this->createMock(IUser::class);

		$this->session = $this->createMock(IUserSession::class);
		$this->session->expects($this->any())
			->method('getUser')
			->willReturn($this->user);

		$this->l = $this->createMock(IL10N::class);

		$this->defaults = $this->createMock(Defaults::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);

		$this->service = new Request(
			$this->groupManager,
			$this->mailer,
			$this->l10nFactory,
			$this->config,
			$this->session,
			$this->l,
			$this->defaults,
			$this->eventDispatcher
		);
	}

	private function getServiceWithSendRequest(?\Exception $exception = null): Request {
		$service = $this->getMockBuilder(Request::class)
			->setConstructorArgs([
				$this->groupManager,
				$this->mailer,
				$this->l10nFactory,
				$this->config,
				$this->session,
				$this->l,
				$this->defaults,
				$this->eventDispatcher,
			])
			->onlyMethods(['sendRequest'])
			->getMock();
		$sendRequest = $service->expects($this->once())
			->method('sendRequest');
		if ($exception !== null) {
			$sendRequest->willThrowException($exception);
		}
		return $service;
	}

	public static function auditProvider(): array {
		return [
			['sendExportRequest', Operation::ExportRequested, 'User %s requested an export of their personal data'],
			['sendDeleteRequest', Operation::DeletionRequested, 'User %s requested the deletion of their account'],
		];
	}

	#[DataProvider('auditProvider')]
	public function testRequestLogsAuditEvent(string $method, Operation $operation, string $message): void {
		$this->user->method('getUID')
			->willReturn('beren');
		$this->eventDispatcher->expects($this->once())
			->method('dispatchTyped')
			->willReturnCallback(function (CriticalActionPerformedEvent $event) use ($operation, $message): void {
				$this->assertSame($message, $event->getLogMessage());
				$this->assertSame(['userId' => 'beren'], $event->getParameters());
				$this->assertSame($operation->value, $event->getOperation());
			});

		$this->getServiceWithSendRequest()->$method();
	}

	#[DataProvider('auditProvider')]
	public function testFailedRequestIsNotLogged(string $method): void {
		$this->eventDispatcher->expects($this->never())
			->method('dispatchTyped');
		$this->expectException(HintedRuntime::class);

		$this->getServiceWithSendRequest(new HintedRuntime('No mail was sent successfully', 'hint'))->$method();
	}

	public static function templateProvider() {
		return [
			[
				'getExportTemplate',
				'data_request.Export',
				'Personal data export request'
			],
			[
				'getDeletionTemplate',
				'data_request.Deletion',
				'Account deletion request'
			]
		];
	}

	/**
	 * @param $method
	 * @param $templateId
	 * @param $expectedSubject
	 */
	#[DataProvider('templateProvider')]
	public function testTemplates($method, $templateId, $expectedSubject) {
		$adminUid = 'elu-thingol';
		$adminName = 'Elu Thingol';
		$adminLang = 'qya';
		$admin = $this->createMock(IUser::class);
		$admin->expects($this->any())
			->method('getUID')
			->willReturn($adminUid);
		$admin->expects($this->any())
			->method('getDisplayName')
			->willReturn($adminName);

		$this->config->expects($this->atLeastOnce())
			->method('getSystemValue')
			->with('default_language')
			->willReturn('tlh');
		$this->config->expects($this->atLeastOnce())
			->method('getUserValue')
			->with($adminUid, 'core', 'lang', 'tlh')
			->willReturn($adminLang);

		$l = $this->createMock(IL10N::class);
		$l->expects($this->atLeast(3))
			->method('t')
			->willReturnArgument(0);

		$this->l10nFactory->expects($this->once())
			->method('get')
			->with('data_request', $adminLang)
			->willReturn($l);

		$template = $this->createMock(IEMailTemplate::class);
		$template->expects($this->once())
			->method('setSubject')
			->with($expectedSubject);
		$template->expects($this->once())
			->method('addHeader');
		$template->expects($this->once())
			->method('addHeading');
		$template->expects($this->once())
			->method('addBodyText');
		$template->expects($this->once())
			->method('addFooter');

		$this->mailer->expects($this->once())
			->method('createEMailTemplate')
			->with($templateId, [])
			->willReturn($template);

		$result = $this->invokePrivate($this->service, $method, [$admin]);

		$this->assertSame($template, $result);
	}

	public static function adminProvider() {
		return [
			[
				[ null ],
				0
			],
			[
				[ 'admin2@sindar.gov' ],
				1
			],
			[
				[ 'admin3@sindar.gov', null, 'admin5@sindar.gov' ],
				2
			]
		];
	}

	/**
	 * @param list<?string> $adminEmails one entry per admin, null for an admin without an email address
	 * @param $adminsWithEmail
	 */
	#[DataProvider('adminProvider')]
	public function testGetAdmins($adminEmails, $adminsWithEmail) {
		$admins = array_map(
			fn (?string $email): IUser => $this->createConfiguredMock(IUser::class, ['getEMailAddress' => $email]),
			$adminEmails,
		);

		$adminGroup = $this->createMock(IGroup::class);
		$adminGroup->expects($this->once())
			->method('searchUsers')
			->with('')
			->willReturn($admins);

		$this->groupManager->expects($this->once())
			->method('get')
			->with('admin')
			->willReturn($adminGroup);

		if ($adminsWithEmail === 0) {
			$this->expectException(HintedRuntime::class);
		}
		$result = $this->invokePrivate($this->service, 'getAdmins');

		$this->assertSame($adminsWithEmail, count($result));
	}

	public static function mailerSendProvider() {
		return [
			[
				false, [], true
			],
			[
				false, ['elu-thingol@sindar.gov'], false
			],
			[
				true, [], false
			]
		];
	}

	/**
	 * @param $sendThrowsException
	 * @param $sendResult
	 * @param $expectedResult
	 */
	#[DataProvider('mailerSendProvider')]
	public function testSendMail($sendThrowsException, $sendResult, $expectedResult) {
		$adminName = 'Elu Thingol';
		$adminMail = 'elu-thingol@sindar.gov';
		$admin = $this->createMock(IUser::class);
		$admin->expects($this->any())
			->method('getEMailAddress')
			->willReturn($adminMail);
		$admin->expects($this->any())
			->method('getDisplayName')
			->willReturn($adminName);

		$template = $this->createMock(IEMailTemplate::class);
		$message = $this->createMock(\OC\Mail\Message::class);
		$message->expects($this->once())
			->method('setTo')
			->with([$adminMail => $adminName]);
		$message->expects($this->once())
			->method('useTemplate')
			->with($template);
		$message->expects($this->once())
			->method('setFrom');

		$this->mailer->expects($this->once())
			->method('createMessage')
			->willReturn($message);

		$sendMocker = $this->mailer->expects($this->once())
			->method('send')
			->with($message);
		if ($sendThrowsException) {
			$sendMocker->willThrowException(new \Exception('Expected Exception'));
		} else {
			$sendMocker->willReturn($sendResult);
		}

		$this->defaults->expects($this->atLeastOnce())
			->method('getName')
			->willReturn('Cloud of Sindar');

		$result = $this->invokePrivate($this->service, 'craftEmailTo', [$admin, $template]);
		$this->assertSame($expectedResult, $result);
	}
}
