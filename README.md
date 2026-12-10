<!--
  - SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# data_request

[![REUSE status](https://api.reuse.software/badge/github.com/nextcloud/data_request)](https://api.reuse.software/info/github.com/nextcloud/data_request)

:man_judge: Nextcloud app to let users request a data export or account removal

## Features

📊 Let users request their own data

💬 Automatic Email sending 

## Audit log

With the `admin_audit` app enabled, the following actions are written to the audit log:

| Operation | Logged when |
| --- | --- |
| `data_request.export.requested` | A user requested an export of their personal data and at least one administrator was notified |
| `data_request.deletion.requested` | A user requested the deletion of their account and at least one administrator was notified |

## Bugs

https://github.com/nextcloud/data_request/issues

## Testing

Running the tests requires `npm` and `docker` to be installed.

On the first run the nextcloud image will be downloaded
which may take a while.

Install cypress and run the end to end tests:

```bash
make test
```
