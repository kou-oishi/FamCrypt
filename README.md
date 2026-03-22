# FamCrypt: Shamir Secure Store

Japanese version: [README.ja.md](README.ja.md)

Shamir Secure Store is a small PHP application for storing private per-user data and disclosing it only after a threshold of approvals has been reached.

In practical use, this project is intended to operate as **FamCrypt**: a system for families, or other small groups with an established degree of trust, who want to keep sensitive information private during normal circumstances but make it available to the group if something serious happens to one member.

It combines:

- per-user encrypted data files
- Shamir Secret Sharing for data key recovery
- email-based approval links
- a lightweight web UI for editing, requesting disclosure, and viewing approved data

This README is split into three parts:

- **User Guide**: day-to-day use of the system
- **Administrator Guide**: setup, operations, and maintenance
- **Developer Guide**: architecture and implementation notes

## User Guide

### Intended Use Cases

FamCrypt is intended for use by families, or similarly trusted groups, where one member’s private information may need to be disclosed to the others only under exceptional circumstances, such as death, severe illness, a serious accident, or any situation in which the person can no longer provide the information themselves. The aim is not to let any one person read that information unilaterally, but to require enough members to approve the request before disclosure takes place.

### What The System Does

Each user has their own encrypted document. A user may request disclosure of another user’s document. Once enough approvals are collected to satisfy the configured threshold, the disclosed document becomes viewable from the dashboard.

This makes the system suitable for storing material that should remain private during normal circumstances, but may need to be disclosed later with group approval, such as recovery information, administrative notes, or family records.

It should therefore be understood as a system for groups with a meaningful level of mutual trust. It is not designed for open or adversarial groups in which members do not broadly trust one another.

### Main User Flows

#### 1. Log in

- Open the login page.
- Enter your username and password.
- If URL-based approval is enabled, complete the emailed confirmation step.

#### 2. Edit your secure data

- Open **Edit Secure Data** from the dashboard.
- Write or update the contents of your document.
- The editor supports autosave, image insertion, backup download, and restore.

#### 3. Change your password

- Open **Change Password** from the dashboard.
- Enter your current password.
- Enter and confirm the new password.

#### 4. Change your email address

- Open **Change Email Address** from the dashboard.
- Submit your new address.
- Follow the confirmation link sent to that address.

#### 5. Request disclosure of another user’s data

- Open **Request Data Disclosure** from the dashboard.
- Select the target user.
- Submit the request.
- Approval emails will be sent to other users.
- The target user will also be notified that a disclosure request has been created for their data.

This flow is designed for exceptional situations, for example where the target user has died, become seriously unwell, or is otherwise unable to disclose the information themselves.

If the target user is still able to use the system, they can cancel the pending disclosure request from their own dashboard.

#### 6. Approve a disclosure request

- Open the approval link received by email.
- Log in if required.
- Approve the request.

#### 7. View disclosed data

- Once the threshold is reached, the dashboard will show a view button for the disclosed user.
- Open the viewer from the dashboard.
- If the disclosed user is still able to manage their own account, they can end disclosure from the dashboard and make the document no longer viewable.

### Language Switching

The UI supports Japanese and English.

- Use the `JP` / `EN` switch in the top-right corner of the page.
- The current selection is stored in the session.
- The default language can be set by the administrator in `config.php`.

### Notes For Users

- The system stores private data in encrypted form.
- Disclosure is not immediate; it depends on the configured threshold.
- The intended model is collective approval in exceptional circumstances, not routine access to another member’s private data.
- A target user who is still active can cancel a pending request against themselves, or end disclosure after it has been completed.
- If you change your password, you will be asked to log in again.
- Backup files are protected with the password you choose when exporting them.

## Administrator Guide

### Requirements

- PHP with OpenSSL support
- Composer
- An SMTP server for email delivery
- Apache with `.htaccess` enabled

### Initial Setup

#### 1. Install dependencies and create `config.php`

```bash
./scripts/init.sh
```

This script:

- creates `config.php`
- installs Composer dependencies

#### 2. Review and edit `config.php`

Important settings include:

- `SYSTEM_NAME`
- `USE_URL_AUTH`
- `DEFAULT_LANG`
- `REQUEST_TTL`
- `MAILSENDER_ADDR`
- `MAILSENDER_HOST`
- `MAILSENDER_USER`
- `MAILSENDER_PASS`
- `MAILSENDER_PORT`

`DEFAULT_LANG` currently accepts:

- `ja`
- `en`

#### 3. Set permissions

```bash
./scripts/set_permission.sh
```

### Creating Users

Create a new user with:

```bash
./scripts/mkuser.php <username> <email>
```

What this does:

- creates the user record
- generates an RSA key pair
- generates a strong initial password automatically
- emails the initial password to the user

After users have been created, initialise Shamir shares and reset encrypted user data:

```bash
./scripts/reset_shamir.php
```

`mkuser.php` now refreshes the Shamir distribution automatically after creating a user, so you do not normally need to run `reset_shamir.php` manually straight afterwards.

Optional threshold override:

```bash
./scripts/reset_shamir.php --threshold=2
```

### Reset Operations

#### Reset application user data but keep configuration

```bash
./scripts/reset_userdata.sh --yes
```

This preserves:

- `config.php`
- source code
- `vendor/`
- `userdata/.htaccess`

This clears:

- `userdata/users/*.json`
- `userdata/data/*.dat`
- `tmps/request/*`
- `tmps/email/*`

#### Reset Shamir state while keeping users

```bash
./scripts/reset_shamir.php
```

This:

- keeps existing users
- regenerates per-user data keys
- redistributes shares
- resets encrypted data files
- clears pending disclosure requests

### What Threshold Means

`SHARE_T` is the minimum number of approved shares required to reconstruct a user’s data key.

In practical terms:

- if `SHARE_T` is `2`, any two valid approvals are enough to make disclosure possible
- if `SHARE_T` is `3`, three valid approvals are required

The threshold is therefore the approval count that must be reached before a disclosed document can be viewed.

`SHARE_N` is the total number of shares distributed across the current user set.

### Useful Commands

```bash
./scripts/init.sh
./scripts/set_permission.sh
./scripts/mkuser.php alice alice@example.com
./scripts/reset_shamir.php
./scripts/reset_shamir.php --threshold=2
./scripts/reset_userdata.sh --yes
```

## Developer Guide

### Architectural Overview

At a high level, the application separates:

- web entry points at repository root
- shared application logic in `app/support/`
- operational scripts in `scripts/`
- persistent encrypted state in `userdata/`
- temporary request and email token state in `tmps/`

The web layer is intentionally lightweight. Most pages act as small controllers that call shared helpers for session handling, encryption, request management, rendering, and translation.

### Directory Layout

```text
.
|-- app/
|   |-- bootstrap.php
|   `-- support/
|       |-- config.php
|       |-- crypto.php
|       |-- i18n.php
|       |-- mail_auth.php
|       |-- page.php
|       |-- paths.php
|       |-- requests.php
|       |-- session.php
|       `-- users.php
|-- assets/
|   |-- css/
|   `-- js/
|-- scripts/
|   |-- init.sh
|   |-- mkuser.php
|   |-- reset_shamir.php
|   |-- reset_userdata.sh
|   `-- set_permission.sh
|-- userdata/
|   |-- .htaccess
|   |-- data/
|   `-- users/
|-- tmps/
|   |-- email/
|   `-- request/
|-- config.php
|-- index.php
|-- dashboard.php
`-- ...
```

### Storage Model

#### `userdata/users/*.json`

Each user JSON file contains account and key material, including:

- username
- email address
- password hash
- password salt
- public key
- password-encrypted private key
- encrypted shares for other users
- self shares

#### `userdata/data/*.dat`

Each data file stores the encrypted document for a single user.

### Web Pages

Public PHP entry points at repository root include:

- `index.php`
- `dashboard.php`
- `edit.php`
- `chg_passwd.php`
- `chg_mail.php`
- `chg_mail_confirm.php`
- `request_access.php`
- `request_approve.php`
- `request_view.php`
- `login_token.php`
- `logout.php`

Shared logic lives in `app/support/`.

### Internationalisation

The application now includes a lightweight i18n layer.

Key points:

- translations live in `app/support/i18n.php`
- the default language comes from `config.php`
- the current UI language is stored in the session
- the language switch is rendered globally through `app/support/page.php`
- email templates that should follow the system default language use `system_default_lang()`

If you add a new UI string:

1. add the key to `app/support/i18n.php`
2. replace the hard-coded string with `tr('your.key')`
3. use `system_default_lang()` for email text that should follow system configuration rather than the current browser session

### Styling

Shared visual styling is provided by:

- `assets/css/basic-style.css`
- `assets/css/edit-style.css`

The current UI aims to remain:

- clean
- mobile-friendly
- simple enough to maintain

### How Shamir Is Used In This System

The system does not split a single global secret for the whole application. Instead, each user has their own data key.

For each target user:

- a fresh 32-byte data key is generated
- that key is used to encrypt the target user’s document
- the data key is converted to hex and split into `n` Shamir shares with threshold `t`

Those shares are then distributed as follows:

- every other user receives one share for that target, encrypted with the recipient’s RSA public key
- the target user also receives `t` self-shares, again encrypted with the target’s RSA public key

This gives two important behaviours:

- a user can reconstruct their own data key during normal login using their self-shares
- a group of members can reconstruct another user’s data key once enough approvals have been collected

The `self_shares` detail is intentional. The target user does not receive just one personal share; they receive enough self-shares to satisfy the threshold on their own. In practice, when the threshold is `t`, the user stores `t` encrypted self-shares for their own document key. This means ordinary day-to-day access does not require anyone else’s approval, while the same underlying Shamir layout still allows collective recovery by other members when disclosure is needed.

In other words, Shamir is being used here as a disclosure control mechanism around each user’s document key.

### Key And Encryption Model

The application uses several layers of key handling.

#### 1. User password

The login password has two roles:

- it is hashed for normal authentication
- it is used to derive an AES key that encrypts the user’s RSA private key

#### 2. User RSA key pair

Each user has:

- a public key stored in the user JSON file
- a private key encrypted with a password-derived key

The RSA keys are used to protect Shamir shares at rest.

#### 3. Per-user data key

Each user’s actual document is encrypted with a separate 32-byte AES key, referred to in the code as `K_data`.

That key is not stored directly in plain form. It is reconstructed either:

- from the user’s self-shares during login
- or from approved disclosure shares when another user’s document is viewed

### Login Flow

The normal login path is:

1. load the user JSON file
2. verify the password hash
3. derive an AES key from the password and stored salt
4. decrypt the RSA private key
5. decrypt the user’s self-shares
6. reconstruct `K_data`
7. store `username`, `k_data`, and decrypted foreign shares in the session

This is why a logged-in session can later:

- edit the user’s own document
- initiate disclosure requests for other users
- approve disclosure requests for others

### Disclosure Request Flow

The disclosure flow works like this:

1. one user requests access to another user’s data
2. the requester’s share for that target is recorded in `tmps/request/<target>.json`
3. approval emails are sent to other eligible users, and the target user is notified as well
4. each approver follows an email link and, after login, contributes their share
5. once the request holds at least `SHARE_T` shares, the request is considered viewable
6. the disclosed document can then be reconstructed and displayed from the dashboard
7. if the target user is still active, they may cancel the pending request or end disclosure later from their own dashboard

The request file therefore acts as a temporary collection point for approved shares.

### How User Data Is Stored

Persistent application state is primarily split between:

- `userdata/users/*.json`
- `userdata/data/*.dat`

#### `userdata/users/*.json`

These files contain identity and key-related material, including:

- authentication hash and salt
- encrypted private RSA key
- public RSA key
- encrypted Shamir shares for other targets
- self-shares for the user’s own data key
- email address

#### `userdata/data/*.dat`

These files contain the encrypted document for each user.

The current implementation stores the encrypted payload as:

- raw binary `IV || ciphertext`

with legacy support for older base64-formatted payloads.

### Temporary Data

The `tmps/` directory holds short-lived operational state.

#### `tmps/request/`

Stores disclosure request JSON files, including:

- target user
- initiator
- creation timestamps
- approvals
- collected shares
- triggered state

#### `tmps/email/`

Stores temporary email token JSON files used for:

- login approval links
- disclosure approval links
- email address confirmation links

### Important Shared Modules

Some of the most important shared modules are:

- `app/support/session.php`
  Manages session state and login reconstruction.
- `app/support/crypto.php`
  Holds cryptographic helpers, key reconstruction, user data encryption, and backup format logic.
- `app/support/requests.php`
  Handles request file persistence and request-state helpers.
- `app/support/mail_auth.php`
  Manages tokenised email flows and SMTP sending.
- `app/support/paths.php`
  Centralises application storage paths.
- `app/support/i18n.php`
  Provides translation lookup and language selection.

### Why `reset_shamir.php` Matters

Whenever the user set changes, the Shamir distribution must also change, because:

- `SHARE_N` depends on the number of users
- each user needs a fresh share set for every target user

That is why user creation now triggers a Shamir refresh automatically. The script recalculates:

- per-user data keys
- distributed shares
- self-shares
- `SHARE_N`
- `SHARE_T`

and clears pending disclosure requests, because existing request files would otherwise refer to an outdated share distribution.

### Current Security Boundary

From a developer’s perspective, the present design should be understood as:

- encrypted at rest
- threshold-controlled for disclosure
- not server-zero-knowledge

The server still performs key reconstruction and document decryption. So although the system is useful for controlled disclosure among users, it does not yet treat the server as an untrusted cryptographic party.

### If You Need To Extend The System

Useful places to start:

- add or change UI copy in `app/support/i18n.php`
- adjust shared rendering or language switch behaviour in `app/support/page.php`
- change cryptographic behaviour in `app/support/crypto.php`
- change disclosure request rules in `app/support/requests.php` and the request-related entry points
- change operational provisioning in `scripts/`

When changing storage formats or key logic, test both:

- normal login and edit flow
- full disclosure request and view flow
