<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\DataRequest\AuditLog;

use OCP\Log\Audit\CriticalActionPerformedEvent;

/**
 * Audit log operations of the data request app.
 */
enum Operation: string {
	case ExportRequested = 'data_request.export.requested';
	case DeletionRequested = 'data_request.deletion.requested';

	/**
	 * Builds the audit event.
	 *
	 * @param array<string, string|int> $parameters named scalar parameters
	 */
	public function event(string $message, array $parameters = []): CriticalActionPerformedEvent {
		return new CriticalActionPerformedEvent($message, $parameters, false, $this->value);
	}
}
