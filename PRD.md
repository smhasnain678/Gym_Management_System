# WarmUp — Gym Management System
## Product Requirements Document (PRD) — Version 2.1-FINAL
**Document Version:** 2.1-FINAL  •  **FYP Target:** February 2027  •  **Status:** Final Completed Specification  
**Project Path:** `J:\xampp\htdocs\FYP`  •  **Base Document:** `PRD.md` (v2.0-DRAFT)

---

## Document Control & Revision Notice

> **Testing Baseline Statement & Final Verification Gate:**  
> The final repository baseline on `chore/final-polish` / `main` is **436 automated tests and 1,612 assertions with 0 failures** across 26 feature test files. This includes all baseline core features, the complete offline fee synchronization engine (`FeePaymentService`, row-level locking via `lockForUpdate`, balance recalculations, strict `Y-m-d` calendar date validation, and overpayment guards), plus all v2.1 multi-role capabilities (4-role authentication, action-level permissions, member code auth, deterministic synthetic emails, assigned record scoping, member workout and diet plans, targeted fee sync mutation deduplication, and full SQLite migration rollback).  
> **All 436 automated tests are green with 0 failures as the final FYP submission baseline.**

> **Schema & SQL Synchronization (✅ Completed):**  
> The `database/warmup.sql` baseline script has been synchronized and sanitized from the post-migration MySQL export (`21` tables: `19` core app tables + `password_reset_tokens` + `migrations`, all `23` migration records across batches `1–6`, and generic seed data only). All 23 PHP migrations remain validated against the SQLite in-memory test runner and tested for clean rollback.

| Field | Detail |
|---|---|
| Product Name | WarmUp |
| Document Type | Product Requirements Document (PRD) |
| Version | 2.1-FINAL |
| Base Version | 2.0-DRAFT (October 2026) |
| Author / Maintainer | FYP Development Team & Antigravity Pair Programmer |
| Primary Platform | Web (Responsive Blade Dashboard + Service Worker PWA) |
| Target Deployment | Local Server Evaluation (XAMPP / PHP 8.2+ / MySQL 8.0) |
| Target Roles | Admin (Gym Owner), Trainer, Receptionist, Member |
| Revision Date | November 2026 (Final) |

---

## Implementation Status Legend

| Symbol | Meaning |
|:---:|---|
| ✅ | **Completed & Verified** — Fully implemented, verified, and backed by automated tests (436 tests passed). |
| 🔶 | **Partial / Scoped** — Partially implemented or verified with conditions (see inline details). |
| ⏳ | **Pending** — Deferred or awaiting manual completion (e.g., MySQL export of `database/warmup.sql`). |
| 💤 | **Out of Scope / Dropped (FYP Final & Easy2Gym SaaS)** — Dropped from FYP evaluation scope or deferred to future multi-tenant SaaS. |

---

## 1. Product Overview

WarmUp is a modern, responsive, offline-first Gym Management System engineered to digitize daily fitness club operations and provide tailored, role-specific portals for administrators, operational staff, trainers, and gym members.

The application operates as a full-featured single-gym platform with an architecture that cleanly separates administrative oversight, front-desk reception workflows, trainer-assigned member management, and member self-service. While running locally and independently for FYP evaluation, its underlying data models, security boundaries, and modular structure serve as the foundation for the future multi-tenant SaaS platform (*Easy2Gym*).

---

## 2. Product Vision & Architecture Principles

To provide an accessible, secure, and resilient gym management ecosystem that eliminates paper registers, enforces strict accountability through granular role-based permissions, ensures continuity of operations for the gym owner, and delivers high-value fitness tools (custom workout routines and nutrition schedules) directly to gym members.

### Core Architecture Principles (v2.1)
1. **Preemptive Route Protection:** Route authorization middleware is implemented on all administrative routes and the offline sync endpoint *before* any non-admin account can exist.
2. **Strict Administrative Hierarchy:** The Gym Owner (Admin) retains sole authority over user onboarding. Public self-registration is strictly disallowed.
3. **Segregated Account Provisioning:**
   - Staff accounts (Trainer, Receptionist) are provisioned exclusively through the User Management Console.
   - Member accounts are provisioned exclusively through the Members module, strictly linked to an existing member record and unique Member Code.
4. **Least-Privilege Scoping:** Trainers operate in a scoped sandbox containing only their assigned members. Receptionists are restricted to front-desk operations without financial expense or system configuration access.
5. **Deterministic Member Identity:** Member login accounts always use a deterministic synthetic email `{code}@member.warmup.local` to completely decouple member authentication from nullable member contact emails and prevent unique constraint collisions.
6. **Online-Only New Portals:** Staff and Member experiences operate strictly online during FYP evaluation. Offline synchronization at `/api/offline/sync` is strictly locked to the Admin role.
7. **Targeted Offline Idempotency:** Client mutation UUIDs (`mutation_id`) and server deduplication via `synced_mutations` are enforced specifically for fee payments (`fee_payment_create`) to prevent duplicate financial records on sync retry.

---

## 3. Goals & Objectives

- ✅ **Operations Digitization:** End-to-end management of members, attendance, plans, fee collection, and gym expenses.
- ✅ **Offline Resilience for Admin:** Client-side queuing via IndexedDB and Service Worker for uninterrupted front-desk operations by the Admin.
- ✅ **Automated Financial Reporting:** Immediate computation of revenue, operational expenses, net profit, and exportable PDF/Excel audits.
- ✅ **Trilingual Interface:** Instant client-side localization across English, Urdu (اردو), and Sindhi (سنڌي).
- ✅ **Robust Fee Payment Engine:** Race-safe row locking (`lockForUpdate`), 2-decimal rounded overpayment guards, strict `Y-m-d` calendar date validation, and atomic balance recalculation.
- ✅ **Preemptive Route Protection:** Immediate permission and role middleware on all administrative routes (`expenses`, `reports`, `settings`, `users`, `backup`, `activity-logs`) and `role:admin` on `/api/offline/sync`.
- ✅ **Three-Option Entry Portal:** Clean entry cards for Gym Owner, Gym Staff, and Gym Member with strict stored-role authority enforcement.
- ✅ **Member Code Authentication:** Secure member access via unique member codes (e.g., `MEM-0001`) and Bcrypt passwords.
- ✅ **Granular Authorization Engine:** Action-level permission strings (e.g., `attendance.add`, `members.view`) stored in `user_permissions (user_id, permission)` governed by role ceilings in `config/permissions.php`.
- ✅ **Assigned Member Privacy:** Strict scoping ensuring trainers only access and record data for members under their direct assignment.
- ✅ **Member-Wise Workout & Diet Prescription:** Direct assignment of exercises and meal schedules per member (master templates excluded).
- ✅ **Targeted Fee Sync Deduplication:** Client UUIDs (`mutation_id`) and server deduplication on `fee_payment_create`.
- ✅ **Regression Gate Maintenance:** Maintained all 284 baseline tests green while adding targeted feature suites for new modules (total 436 passing tests).

---

## 4. Target User Personas & Permissions Overview

| Role | Classification | Primary Responsibilities | Scope of Access | Status |
|---|---|---|---|:---:|
| **Admin** *(Gym Owner)* | System Owner | Full platform control, user account provisioning, financial reporting, expense tracking, settings, backup/restore, offline sync. | Global across all records, reports, configurations, and offline sync. | ✅ Completed |
| **Trainer** | Staff | Track assigned member fitness progress, mark assigned attendance, create/assign member workout and diet plans. | **Strictly scoped** to members explicitly assigned to this trainer (`members.trainer_id`). Online-only. Requires linked `Trainer` record. | ✅ Completed |
| **Receptionist** | Staff | Member check-in/out, new member intake, fee collection, receipt printing, daily attendance monitoring. | Front-desk operational modules; no access to settings, system logs, or financial expense sheets. Online-only. | ✅ Completed |
| **Member** | Customer | View personal membership status, review payment receipts, inspect check-in logs, follow personal workout and diet plans. | **Strictly self-scoped** to the authenticated member's personal record. Read-only on assignments. Online-only. | ✅ Completed |

---

## 5. Entry Screen & Authentication Architecture

### 5.1 Three-Option Entry Screen ✅
The public entry screen (`/login` or landing `/`) provides a branded three-card portal:

1. **Gym Owner (Admin):**  
   - Dedicated portal card leading to administrative credential authentication.
   - Requires registered administrator email and password.
   - Redirects to `/dashboard` upon successful authentication.
2. **Gym Staff (Trainer / Receptionist):**  
   - Unified operational staff login portal.
   - Authenticates staff via registered email and password.
   - Redirects Trainers to `/trainer/dashboard` and Receptionists to `/staff/dashboard`.
3. **Gym Member:**  
   - Dedicated member login portal.
   - Authenticates members using their unique **Member Code** (e.g., `MEM-0001`) and personal password.
   - Redirects authenticated members to `/member/dashboard`.

#### 5.1.1 Entry-Card Mismatch Security Rule ✅
The stored user role in the database is strictly authoritative. If a user enters valid credentials into a card that does not match their assigned role:
- The login attempt is immediately **rejected**.
- A generic error message is returned: *"Invalid credentials for this portal."*
- Examples: An Admin attempting to log in through the Member card is rejected. A Member attempting to log in through the Staff card is rejected. A Receptionist attempting to log in through the Owner card is rejected.

### 5.2 Member Authentication Architecture ✅
- **Identifier Strategy:** Members authenticate using their unique **Member Code** (format: `MEM-XXXX`, zero-padded sequential number, e.g., `MEM-0001`) plus a secure password.
- **Strictly No Code-Only Authentication:** Member codes alone NEVER grant access. A password hashed with Bcrypt (minimum 8 characters) is strictly mandatory.
- **Deterministic Synthetic Email Rule:**  
  - Because `users.email` is `NOT NULL UNIQUE` while `members.email` is nullable and subject to soft-delete reuse, member login accounts **ALWAYS** use the deterministic synthetic email `{code}@member.warmup.local` (e.g., `mem-0001@member.warmup.local`).
  - The member's real email (if provided) remains strictly in `members.email` for communication and notifications. This completely prevents unique constraint collisions in `users` and eliminates email dependency for member logins.
- **Code Generation & Uniqueness:**
  - A unique `code` column (`VARCHAR(20) UNIQUE`) is added to the `members` table.
  - Codes are generated using a dedicated `member_code_sequences` counter table with atomic increments. Eloquent model hooks or `MAX(id)` / `MAX(code)` queries are strictly prohibited to prevent concurrency collisions and string lexicographical sorting overflow.
  - An initial migration backfills sequential unique codes (`MEM-0001`, `MEM-0002`, etc.) based on `id` order for all existing members and initializes the `member_code_sequences` counter table.
- **Access Restrictions:**
  - If a member record has no linked `user_id`, login attempts with that member code are rejected with an explicit message directing the member to the front desk.
  - If a member is suspended (`status = 'suspended'`) or soft-deleted, login authentication is immediately blocked.
  - Soft-deleting a member record automatically sets their linked user account to inactive (`users.is_active = false`).

### 5.3 Account Provisioning, Linkage & Lifecycle ✅
- **Strictly No Public Self-Registration:** There is no public `/register` route. All user accounts are provisioned exclusively by the Admin (Gym Owner).
- **Segregated Provisioning Architecture:**
  1. **User & Staff Management Console:** Admin provisions **Trainer** and **Receptionist** accounts only.
     - Creating a Trainer account **mandatorily requires** selecting an existing unlinked `Trainer` record (`trainers.user_id` is required).
     - Creating a Receptionist account requires name, email, and password.
  2. **Members Module:** Admin provisions **Member** login accounts exclusively from the Member Detail view (`/members/{member}`).
     - Triggered via an explicit "Create Login Account" action.
     - Automatically assigns the synthetic email `{code}@member.warmup.local`.
     - Generates an initial random password (minimum 8 characters) displayed once to the Admin with a copy button.
- **Account Linkage Schema:**
  - `members.user_id`: Nullable foreign key referencing `users.id`, with a `UNIQUE` constraint and `nullOnDelete()`.
  - `trainers.user_id`: Nullable foreign key referencing `users.id`, with a `UNIQUE` constraint and `nullOnDelete()`.
- **Safe Linking & Deletion Rules:**
  - **`nullOnDelete()` Guarantee:** If an Admin deletes a `users` login account, the foreign key on `members` or `trainers` is set to `NULL`. **The underlying business record, attendance history, membership history, and fee transactions are preserved completely.**
  - **Deletion Handling:** Soft-deleting a member or deleting a trainer automatically deactivates their linked user account (`users.is_active = false`).
  - **Unlinking:** An Admin can unlink a user account from a member record at any time without deleting the underlying member record (`users.is_active` is set to `false` when unlinked).
- **Password Policy & Temporary Passwords (Decision 2B & 3A — 🔶 Partial):**
  - Minimum 8 characters for all accounts. Admin-generated (or admin-supplied) initial passwords for members.
  - The dashboard UI renders a dismissible banner when `session('temporary_password')` or `is_temporary_password` is present: *"You are using a temporary password. Click here to change it in your Profile."* Automatic flagging of admin-generated passwords upon login is not wired in the authentication flow (`🔶 Partial`).
  - Login endpoints are rate-limited to mitigate brute-force attacks.

---

## 6. Role-Based Access Control (RBAC) & Security Rules

### 6.1 Fixed Four-Role Architecture ✅
WarmUp implements a clean, fixed four-role model stored directly on the `users` table:
`$table->enum('role', ['admin', 'trainer', 'receptionist', 'member']);`

- **Migration Backfill & No DB Default:** The schema migration backfills all existing users to `'admin'`, and then specifies **NO database default**.
- The role must always be explicitly defined upon user creation.
- Test factories must explicitly declare the target role.

### 6.2 Action-Level Permissions Architecture ✅

#### 6.2.1 Permission Strings & Storage
Permissions are defined as fine-grained, action-level strings carrying **no scope suffix**:
`members.view`, `members.create`, `members.edit`, `attendance.view`, `attendance.add`, `fees.view`, `fees.collect`, `workouts.manage`, `diets.manage`.

Stored in a lean `user_permissions` table:
- `id` (auto-increment primary key)
- `user_id` (foreign key to `users.id`, cascade on delete)
- `permission` (string, max 50)
- `UNIQUE (user_id, permission)`
- Row existence denotes permission granted; row absence denotes permission denied.

#### 6.2.2 Role Ceilings (`config/permissions.php`)
Every role has an immutable ceiling defined in configuration that no user-level assignment can exceed:

```php
return [
    'ceilings' => [
        'trainer' => [
            'members.view',       // Always scoped to assigned members in policy/query
            'attendance.view',    // Always scoped to assigned members
            'attendance.add',     // Always scoped to assigned members
            'workouts.manage',    // Always scoped to assigned members
            'diets.manage',       // Always scoped to assigned members
        ],
        'receptionist' => [
            'members.view',
            'members.create',
            'members.edit',
            'attendance.view',
            'attendance.add',
            'fees.view',
            'fees.collect',
        ],
        'member' => [], // Fixed self-service portal permissions; no configurable toggles
    ],
    'admin_invariants' => [
        'expenses.*',
        'reports.*',
        'settings.*',
        'users.*',
        'backup.*',
        'activity_logs.*',
        'members.delete',
    ],
];
```

#### 6.2.3 Evaluation Precedence (Deny Overrides Allow)
1. **Admin Invariants:** If a requested route or action belongs to the Admin Invariants, non-admin accounts are immediately rejected with `403 Forbidden`.
2. **Role Ceiling Guard:** If the requested permission is outside the user's role ceiling, authorization immediately fails with `403 Forbidden`.
3. **User Grant Check:** If within the ceiling, the user must have an explicit record in `user_permissions`.
4. **Admin Bypass:** Users with `role = 'admin'` bypass individual permission checks.

### 6.3 Preemptive Route Protection Order ✅
To prevent unauthorized access before user accounts can even be provisioned:
- Permission and role middleware are applied across all existing administrative routes (`expenses`, `reports`, `settings`, `users`, `backup`, `activity-logs`) and `/api/offline/sync` in the earliest foundation branch, **BEFORE** the Add User console is made accessible.

### 6.4 Explicit Action-Level Enforcement Rules ✅
1. **Trainer Scoping Invariant:** Any query fetching members, attendance, or plan assignments for a user with `role = 'trainer'` MUST append `where('trainer_id', $user->trainer->id)`. Unauthorized access attempts immediately return HTTP `403 Forbidden`. Permission strings use clean names (`members.view`), with scoping enforced strictly in Policies and Query Scopes.
2. **Receptionist Financial Guard:** Receptionists can collect fees and print receipts (`fees.collect`), but are strictly barred from deleting payments, altering closed transaction records, or accessing expense sheets and net profit figures.
3. **Member Self-Isolation Invariant:** Members can query only records where `member_id == Auth::user()->member->id`. Any attempt to view another member's profile or plans returns `403 Forbidden`.

---

## 7. Core Modules — Functional Requirements

### 7.1 Dashboard Module ✅
- **Admin Dashboard (Preserved ✅):** Renders all 13 existing executive widgets:
  1. Total Members, 2. Active Members, 3. Today's New Members, 4. Active Trainers count, 5. Today's Check-ins, 6. Monthly Revenue, 7. Monthly Expenses, 8. Net Profit, 9. Pending Fees, 10. Memberships Expiring Soon, 11. Membership Statistics chart (ApexCharts donut), 12. Recent Activities feed, 13. Quick Actions panel.
- **Receptionist Dashboard (`/staff/dashboard`) (Decision 1A — ✅):**
  - Operational desk metrics only: Today's Total Check-ins, Active Members on Floor, Today's Pending Fees count.
  - Quick Actions: Add Member, Mark Attendance, Collect Fee.
  - **Strictly no revenue, expense, or net profit figures.**
- **Trainer Dashboard (`/trainer/dashboard`) (Decision 1C — ✅):**
  - Assigned metrics only: Total Assigned Members, Today's Assigned Check-ins, Assigned Members Expiring Soon.
  - Quick Actions / Shortcuts: Mark Attendance, Assigned Members (with sidebar links for Workout Plans and Diet Plans when permitted).
- **Member Dashboard (`/member/dashboard`) (✅):**
  - Personal fitness hub: Active Membership status card with real-time remaining days countdown, Pending Balance card, This Month Check-ins count, Recent Check-ins table, Fee Payments & Receipts table with `View Receipt` links, Active Workout Routine preview, and Active Diet Schedule preview.
- **Temporary Password Banner (Decision 2B — 🔶 Partial):**
  - Banner view and dismissal work when `session('temporary_password')` is set (*"You are using a temporary password. Click here to change it in your Profile."*), but automatic session flagging on login with an admin-generated password is not yet wired.

### 7.2 Global Search Module ✅
- **Baseline Capabilities (Preserved ✅):** Navbar search searching Members, Trainers, and Plans via `GET /api/search?q=`.
- **v2.1 Scoping Rule (✅):** For Trainers, search results in the member category are strictly restricted to assigned members only. For Members, global search is hidden.

### 7.3 Member Management Module ✅
- **Baseline Capabilities (Preserved ✅):** Add, Edit, Soft-Delete members; profile photo upload; medical notes, emergency contact info; membership assignment and renewal; status toggle (`active` ↔ `suspended`).
- **v2.1 Extensions (✅):**
  - Display unique sequential **Member Code** (`code`).
  - Dedicated "Create Login Account" action generating a `users` account with synthetic email `{code}@member.warmup.local` and initial random password.
  - Soft-deleting a member automatically deactivates their linked login account (`is_active = false`).
  - Member detail view displaying Workout Plans and Diet Plans sections (visibility gated to Admin, assigned Trainer with plan permission, or the Member themselves) alongside Attendance and Payment history.
  - Admin-only Member Portal Account card (`create-login`, `reset-password`, `reactivate-login`, `unlink-login`).

### 7.4 Trainer & Staff Management Module ✅
- **Baseline Capabilities (Preserved ✅):** Add, Edit, Delete trainer records; specialization, salary, photo upload, active toggle; Trainer Show page with assigned member list and count.
- **v2.1 Extensions (✅):**
  - Trainer account creation in User Management requires linking an existing `Trainer` record (`trainers.user_id`).
  - Deleting a trainer (`TrainerController::destroy`) automatically deactivates their linked user account (`is_active = false`).

### 7.5 Attendance Management Module ✅
- **Baseline Capabilities (Preserved ✅):** Check-in, check-out, duplicate check-in protection, automatic exclusion of suspended members.
- **v2.1 Extensions (✅):**
  - Trainers view and mark attendance only for their assigned members.
  - Receptionists retain access to mark attendance for all active members.
  - Members have read-only access to their personal monthly attendance calendar.

### 7.6 Membership Plan Management Module ✅
- **Baseline Capabilities (Preserved ✅):** Full CRUD via `MembershipPlanController`, plan name, price, duration, active toggle, sort ordering. Admin only.

### 7.7 Fee Management Module ✅
- **Baseline Capabilities (Preserved ✅):** Payment recording, race-safe `lockForUpdate` row locking, 2-decimal rounded overpayment guards, pending fee list, printable fee receipts at `/fees/receipt/{payment}`.
- **v2.1 Extensions (✅):**
  - Receptionists can record payments and print receipts, but cannot alter or delete past payment records.
  - Trainers can view/print receipts for their assigned members via `/fees/receipt/{payment}` (controller checks `member.trainer_id`).
  - Members can view and download their personal payment history and digital receipts.

### 7.8 Expense Management Module ✅
- **Baseline Capabilities (Preserved ✅):** Operational expenses, categories, receipt attachments. Restricted exclusively to **Admin**.

### 7.9 Reports & Analytics Module ✅
- **Baseline Capabilities (Preserved ✅):** All 8 reports with PDF, Excel, and print exports. Restricted exclusively to **Admin**.

### 7.10 Notifications & Reminders Module 🔶
- **Baseline Capabilities (Preserved ✅):** Unread count polling, notification list, mark as read (`NotificationController`).
- **Role-Routed Notifications (💤 Future Scope):** Trainer alerts scoped to assigned members and Member personal renewal reminders are deferred to post-FYP future scope; current notifications are global across authenticated users.

### 7.11 Activity Log Module ✅
- **Baseline Capabilities (Preserved ✅):** Paginated audit trail tracking 16 confirmed CRUD events. Restricted exclusively to **Admin**.

### 7.12 Settings & Custom Branding Module ✅
- **Baseline Capabilities (Preserved ✅):** Gym branding, colors (`--gym-primary`, `--gym-secondary`), brand split position, logo upload, backup & restore. Restricted exclusively to **Admin**.

---

## 8. Multi-Language Support ✅

- ✅ English (`lang/en.json`)
- ✅ اردو — Urdu (`lang/ur.json`)
- ✅ سنڌي — Sindhi (`lang/sd.json`)

Language selection is persisted to settings and applied immediately across all views. RTL styles and Nastaliq typography are fully preserved.

---

## 9. New Core Modules (v2.1 Requirements)

### 9.1 User & Staff Management Console ✅
An administrative console for provisioning and governing staff access (Admin only):
- **Target Roles:** Add User form allows creating accounts for **Trainer** and **Receptionist** roles only.
- **Trainer Linkage Constraint:** When selecting role Trainer, selecting an unlinked `Trainer` record is **mandatory** (`trainers.user_id`).
- **Permission Matrix:** Checkbox grid allowing Admin to toggle permissions within the role ceiling defined in `config/permissions.php`.
- **Account State:** Admin can deactivate user access (`is_active = false`) without affecting underlying business records.
- **Exclusion:** Member accounts are excluded from this console (managed in the Members module).

### 9.2 Workout Plan Management Module ✅
A member-wise exercise prescription module (Online-Only during FYP):
- **Direct Member Plans (`member_workout_plans` & `member_workout_exercises`):**
  - Plans are created directly for an individual member. Reusable master templates are eliminated.
  - Plan attributes: Member ID, created-by user ID, plan name, fitness goal (Bulking, Cutting, Maintenance), start date, end date, status, notes.
  - Exercise items: Exercise name, target muscle group (Chest, Back, Legs, Shoulders, Arms, Core), sets, reps, rest interval (seconds), order index.
- **Scoping:** Trainers can create/edit plans **only for their assigned members**. Members have read-only access to their routine via the Member Portal.

### 9.3 Diet & Nutrition Plan Management Module ✅
A member-wise dietary guidance module (Online-Only during FYP):
- **Direct Member Plans (`member_diet_plans` & `member_diet_meals`):**
  - Plans are created directly for an individual member. Reusable master templates are eliminated.
  - Plan attributes: Member ID, created-by user ID, plan name, fitness goal, target calories, macronutrient targets (protein g, carbs g, fat g), start date, end date, status, notes.
  - Meal items: Meal name (Breakfast, Lunch, Pre-Workout, Dinner), timing, food items, portion size, calories, protein g, carbs g, fat g, order index.
- **Scoping:** Trainers can create/edit plans **only for their assigned members**. Members have read-only access to their schedule via the Member Portal.

### 9.4 Member Portal Module ✅
A dedicated self-service portal for gym members:
- **Active Membership Status:** Status card with real-time remaining days countdown.
- **Attendance Calendar:** Read-only personal monthly attendance history and attendance percentage.
- **Digital Fee Receipts:** Personal payment history with printable/downloadable digital receipts.
- **Workout Routine View:** Interactive routine displaying exercise items, sets, reps, and trainer notes.
- **Diet Schedule View:** Daily meal schedule displaying meals, portions, and calorie/macro goals.
- **Profile Management:** Capability to update personal name, contact phone number, and password via `/profile` (member portal synthetic email `{code}@member.warmup.local` is immutable; member emergency contact fields remain staff/admin-managed in the Members module).

---

## 10. Offline-First Architecture & Security Lockdown

### 10.1 Baseline Capabilities Preserved & Admin Lockdown ✅
- Client-side storage via IndexedDB (`warmup_offline` DB, `action_queue` store) and Service Worker caching (`public/sw.js`).
- Background synchronization upon network reconnect (`POST /api/offline/sync`, batch size 50).
- LWW conflict resolution using `client_updated_at` timestamps.
- **Admin-Only Endpoint (✅):** `POST /api/offline/sync` is strictly restricted to the **Admin** role via route middleware. Non-admin sync attempts return HTTP `403 Forbidden`.
- **Online-Only Staff & Members (🔶 Partial — Server-Enforced):** Server sync is locked strictly to Admin (`role:admin`), while client-side JavaScript in `resources/js/offline.js` does not conditionally suppress offline helper initialization by user role.

### 10.2 Targeted Mutation Deduplication (Fee Payments Only) ✅
To prevent double payments caused by network drops during sync retry:
1. **Client-Generated Mutation UUID:** When queueing an offline `fee_payment_create` action, `resources/js/offline.js` generates and attaches a UUIDv4 `mutation_id`.
2. **Server-Side Deduplication Table (`synced_mutations`):**
   - The server stores `(mutation_id CHAR(36) PRIMARY KEY, user_id, action_type, created_at)`.
   - When processing a `fee_payment_create` action with an already-recorded `mutation_id`, the server skips re-execution and returns a cached success response.
   - Deduplication is targeted strictly to `fee_payment_create`.

### 10.3 Dropped Requirements / Out of Scope (FYP Final) 💤
The following capabilities were evaluated and explicitly dropped from the FYP final implementation:
- **Client-Side Storage Encryption:** IndexedDB AES-GCM-256 data encryption and key management dropped from FYP scope.
- **Multi-Role Offline Synchronization:** Staff (Trainers, Receptionists) and Members are strictly online-only; offline queuing and sync are restricted entirely to the Admin role.
- **Stale Trainer Conflict Resolution:** Stale trainer offline conflict resolution (`STALE_TRAINER_ASSIGNMENT`) dropped.
- **Master Plan Templates:** Reusable master template libraries for Workout Plans (`workout_templates`) and Diet Plans (`diet_templates`) dropped in favor of direct member-wise plan assignment.

---

## 11. Database Schema Evolution & Migrations ✅

To support v2.1 capabilities while strictly preserving the existing 15 baseline migrations, all 8 v2.1 migration files (11 schema operations across 23 total migration files) have been executed, verified, and backed by automated rollback tests. Synchronization of `database/warmup.sql` is **✅ Completed**.

```
Existing Baseline Tables (Preserved — 15 Migrations):
  users, gym_settings, membership_plans, trainers, members,
  member_memberships, attendances, fee_payments, expense_categories,
  expenses, notifications, activity_logs, password_reset_tokens,
  branding columns on gym_settings

Completed v2.1 Schema Migrations (Executed & Verified — 8 Migrations):
  1. Add `role` enum ('admin', 'trainer', 'receptionist', 'member') to `users`
     (backfills existing users to 'admin', then NO database default on MySQL).
  2. Create `user_permissions` table (id PK, user_id FK, permission VARCHAR(50), UNIQUE(user_id, permission)).
  3. Add `code` (VARCHAR(20) UNIQUE) to `members` table (with sequential backfill).
  4. Create `member_code_sequences` table (atomic counter for sequential codes).
  5. Add `user_id` (nullable FK, UNIQUE, nullOnDelete) to `members` and `trainers` tables.
  6. Create `member_workout_plans` and `member_workout_exercises` tables.
  7. Create `member_diet_plans` and `member_diet_meals` tables.
  8. Create `synced_mutations` table (mutation_id CHAR(36) PRIMARY KEY, user_id, action_type, created_at).

SQL Dump Synchronization:
  - ✅ Completed: `database/warmup.sql` synchronized and sanitized from post-migration MySQL export (21 tables, 23 migrations in batches 1-6, generic seed data only).
```

### Foreign-Key Deletion & SQLite Compatibility Rules:
1. **Non-Cascading Account Deletions:**
   - Both `members.user_id` and `trainers.user_id` use `nullOnDelete()`. Deleting a login account sets the foreign key to NULL, fully protecting business records.
2. **SQLite In-Memory Test Compatibility:**
   - Tests execute using `<env name="DB_CONNECTION" value="sqlite"/>` and `<env name="DB_DATABASE" value=":memory:"/>`.
   - Migration `down()` methods must drop foreign keys before dropping columns, wrapping constraint operations defensively to ensure clean rollbacks under SQLite.
3. **Synchronized SQL File (✅ Completed):**
   - `database/warmup.sql` has been updated for v2.1-FINAL from the post-migration MySQL export with all `21` tables (`19` core app tables + `password_reset_tokens` + `migrations`), all `23` migration rows (batches `1–6`), and sanitized generic seed data (`member_code_sequences.last_value = 0`, zero personal/dev records).

---

## 12. Technology Stack & Package Manifest

### Frontend ✅
- HTML5 (Laravel Blade templates)
- Tailwind CSS (via Vite build pipeline, `resources/css/app.css`)
- JavaScript (ES6 modules via Vite, `resources/js/app.js` + `resources/js/offline.js`)
- Lucide Icons (loaded via CDN)
- ApexCharts (loaded via CDN — used on Dashboard)
- SweetAlert2 (included in `app.js` for confirmation dialogs)
- IndexedDB (client-side offline storage for Admin)
- Service Worker (`public/sw.js` and `public/offline.html`)

### Backend ✅
- PHP 8.2+
- Laravel Framework (v11.x)
- Laravel Blade templating engine
- Laravel Middleware (auth, guest, locale, role, permission)
- Eloquent ORM (parameterized queries, relationships, soft deletes)
- `barryvdh/laravel-dompdf` (PDF report exports)
- `maatwebsite/laravel-excel` (Excel spreadsheet exports)

### Database ✅
- MySQL 8.0 (production / local XAMPP runtime)
- SQLite in-memory (automated testing runtime via `phpunit.xml`)

---

## 13. UI / UX & Layout Specifications

- **Sidebar Navigation Location:** Embedded in [`resources/views/layouts/app.blade.php`](file:///j:/xampp/htdocs/FYP/resources/views/layouts/app.blade.php) (lines 48 to 221).
- **Dynamic Role Navigation:** Sidebar links render conditionally based on `auth()->user()->role` and specific permissions:
  - Admin: Full navigation (Dashboard, Plans, Members, Trainers, Attendance, Fees, Expenses, Reports, Users, Profile, Settings, Logs).
  - Trainer: Scoped navigation (Trainer Dashboard, Assigned Members, Assigned Attendance, Workout Plans, Diet Plans, Profile).
  - Receptionist: Desk navigation (Staff Dashboard, Members, Attendance, Fees, Profile).
  - Member: Minimal sidebar navigation (Member Dashboard, Profile) with Attendance, Receipts, Workout Routine, and Diet Schedule cards rendered directly on `/member/dashboard`.
- **Theme Modes & Brand Colors:** Light/Dark themes and customizable `--gym-primary` and `--gym-secondary` colors are preserved across all role layouts.

---

## 14. Security & Compliance Requirements

- ✅ **Password Hashing:** Bcrypt encryption on all passwords via `Hash::make()`.
- ✅ **CSRF Protection:** `@csrf` enforced on all POST/PUT/DELETE forms.
- ✅ **SQL Injection Safeguard:** Parameterized queries via Eloquent ORM.
- ✅ **XSS Protection:** Blade auto-escaping `{{ }}` on all user inputs.
- ✅ **Preemptive Route Protection:** Administrative routes protected by permission/role middleware before non-admin accounts exist.
- ✅ **Entry-Card Mismatch Rejection:** Stored user role is authoritative; card mismatch returns generic error.
- ✅ **Synthetic Member Emails:** Zero unique constraint collisions on member accounts using `{code}@member.warmup.local`.
- ✅ **Assigned Record Scoping:** Controller-level and policy-level tenant checks enforcing trainer-member assignment.
- ✅ **Admin-Only Offline Sync:** Route middleware restricting `/api/offline/sync` to Admin role.
- ✅ **Targeted Fee Sync Deduplication:** `synced_mutations` table preventing duplicate fee payments.
- ✅ **Non-Cascading Deletions:** `nullOnDelete()` foreign keys protecting business records.

---

## 15. Testing & Quality Assurance Roadmap

### 15.1 Regression Gate Statement
The initial **284 automated tests and 882 assertions with 0 failures** on `main` served as an unbreakable regression gate throughout development. With the completion of all v2.1 capabilities and final polish fixes, the final regression baseline stands at **436 tests and 1,612 assertions with 0 failures** across 26 feature test files.

### 15.2 Verified v2.1 Test Suites ✅
1. `tests/Feature/MemberCodeAuthTest.php`:
   - Login via Member Code (`MEM-XXXX`) + password.
   - Rejection of code-only login attempts (password required).
   - Rejection of unlinked member codes.
   - Rejection of suspended members (`status = 'suspended'`).
   - Rejection of soft-deleted members.
   - Entry-card mismatch rejection: user attempting to log in via non-matching card receives generic error.
   - Correct role-based redirects upon successful login.
2. `tests/Feature/RoleAccessTest.php`:
   - Preemptive protection: non-admins receive 403 on expenses, reports, settings, users, backup, activity logs.
   - Role ceiling enforcement: user cannot be granted permissions outside role ceiling.
   - Trainer scoping: Trainer can view and mark attendance only for assigned members; unassigned member access returns 403.
   - Receptionist restrictions: Receptionist can mark attendance and collect fees; blocked from expenses/reports/settings.
   - Member self-isolation: Member can only view own profile and assignments; accessing another member returns 403.
3. `tests/Feature/UserManagementTest.php`:
   - Admin can list, create, and deactivate staff accounts.
   - Add User form allows creating Trainer and Receptionist accounts only.
   - Creating a Trainer account strictly requires an unlinked `Trainer` record.
   - Permission checkboxes toggle grants within role ceiling.
   - Non-admin access to user management returns 403.
4. `tests/Feature/MemberAccountTest.php`:
   - Admin can create a login account for an active member.
   - User account created with synthetic email `{code}@member.warmup.local`.
   - Initial random password generated and displayed.
   - Soft-deleting member sets linked user `is_active = false`.
   - Unlinking account sets `user_id = null` and deletes user without harming member data.
5. `tests/Feature/MemberWorkoutAndDietPlansTest.php`:
   - Trainer creates/updates workout plans for assigned members.
   - Trainer creates/updates diet plans for assigned members.
   - Trainer blocked from creating/updating plans for unassigned members (403).
   - Member can view own active workout and diet plan in portal.
   - Member blocked from editing plans or viewing other members' plans.
   - Plan cards on member show page guarded by permission.
   - DB::transaction wrapping for plan inactivation and creation/update rollback.
6. `tests/Feature/OfflineSyncAdminDedupTest.php`:
   - Route guard: `/api/offline/sync` returns 403 for Trainer, Receptionist, Member, and guests.
   - Admin can sync valid offline batch.
   - `mutation_id` deduplication: submitting duplicate `fee_payment_create` mutation returns cached success, does not insert duplicate payment, does not double-decrement balance.
7. `tests/Feature/MigrationRollbackTest.php`:
   - Clean migration execution (`migrate:fresh`) and rollback (`migrate:reset`) under SQLite in-memory runner with all 23 migration files (19 domain tables).
8. `tests/Feature/ReceptionistPlanRoutesBlockedTest.php`:
   - Route-list and route-collection audit asserting all 14 workout-plan and diet-plan routes return HTTP 403 Forbidden for Receptionists.
9. `tests/Feature/TrainerTest.php` & `tests/Feature/ProfileTest.php` (v2.1 Polish Additions):
   - Deleting a trainer deactivates the linked user account (`is_active = false`).
   - Member users cannot modify their synthetic `@member.warmup.local` email via `/profile`.

---

## 16. Quantified Success Metrics

- 🔶 **Member Onboarding Speed (Design Target — Unbenchmarked):** Admin or Receptionist can complete member registration and plan assignment in under 2 minutes.
- 🔶 **Attendance Speed (Design Target — Unbenchmarked):** Attendance marking for a 20-member class completes in under 1 minute.
- 🔶 **Report Generation (Design Target — Unbenchmarked):** PDF and Excel exports generate in under 3 seconds.
- 🔶 **Search Latency (Design Target — Unbenchmarked):** Global search returns categorized results in under 500ms.
- ✅ **Authentication Gate Reliability:** 100% of unauthorized cross-role or cross-trainer requests return HTTP `403 Forbidden`.
- ✅ **Fee Sync Idempotency:** 100% of retried offline fee payments deduplicated; 0 duplicate financial records created.

---

## 17. Assumptions & Technical Constraints

1. **Local Evaluation Runtime:** Evaluated locally via XAMPP (Apache, PHP 8.2+, MySQL 8.0).
2. **Browser Standards:** Client browsers support modern ECMAScript, Service Workers, and IndexedDB.
3. **Admin Provisioning:** The Gym Owner is the root administrator responsible for provisioning staff and member credentials.
4. **Member Linkage Independence:** Gyms may manage member records as offline desk entities without generating web logins.
5. **No Paid Dependencies:** All notifications, reports, and calculations execute entirely in-house without paid external API subscriptions.
6. **Online Staff & Members:** Non-admin roles operate online; offline sync is reserved for the Admin.

---

## 18. Future Roadmap & Excluded Scope (Post-FYP SaaS) 💤

The following capabilities were evaluated and intentionally excluded/dropped from the FYP evaluation:
- **Client-Side Storage Encryption:** IndexedDB AES-GCM-256 data encryption and key management dropped from FYP scope.
- **Multi-Role Offline Synchronization:** Multi-role offline synchronization matrix and offline queuing for Trainers, Receptionists, or Members dropped (staff and members are online-only).
- **Stale Trainer Conflict Resolution:** Stale trainer offline conflict resolution (`STALE_TRAINER_ASSIGNMENT`) dropped.
- **Master Plan Templates:** Reusable master template libraries for Workout Plans (`workout_templates`) and Diet Plans (`diet_templates`) dropped in favor of direct member-wise plan assignment.
- **Offline Plan Creation:** Offline creation and synchronization of workout and diet plan assignments.
- **Role-Routed Notifications:** Per-role notification filtering (assigned-member alerts for Trainers and personal renewal reminders for Members) deferred to future scope.
- **Automatic Temporary-Password Session Flagging & Member Email Self-Service Removal:** Automatic flagging on first login with admin-generated password and client-side JS offline suppression for non-admin roles deferred to future scope.
- **Full Multi-Tenant Architecture:** `gym_id` database scoping across distinct gym tenants (deferred to *Easy2Gym* SaaS).
- **Live Payment Gateways:** Stripe, JazzCash live gateway, EasyPaisa live gateway.
- **Automated Messaging Gateways:** Automated SMS / WhatsApp messaging gateways (requires paid third-party APIs).
- **Native Mobile Applications:** iOS / Android mobile applications.

---

## Appendix: Version 2.1 Changelog

| Version | Scope / Change Description | Impacted Sections |
|---|---|---|
| **2.1** | **Preemptive Route Protection:** Applied permission and role middleware to administrative routes before non-admin accounts exist. | § 2, § 6.3, § 14 |
| **2.1** | **Explicit Role Creation:** `users.role` migration backfills existing users to `'admin'`, with no DB default; role is explicit on creation. | § 6.1, § 11 |
| **2.1** | **Action-Level Permissions:** Replaced module toggles with permission strings (e.g. `attendance.add`) stored in `user_permissions (user_id, permission)` with role ceilings in `config/permissions.php`. Removed scope suffixes from names. | § 2, § 6.2, § 11 |
| **2.1** | **Segregated Account Provisioning:** Add User form provisions Trainer and Receptionist accounts only. Trainer role requires a linked `Trainer` record. Member accounts provisioned from Members module. | § 2, § 5.3, § 9.1 |
| **2.1** | **Deterministic Synthetic Member Emails:** Member login accounts ALWAYS use `{code}@member.warmup.local`, preventing email unique constraint collisions. | § 2, § 5.2, § 14 |
| **2.1** | **Entry-Card Mismatch Rejection:** Stored user role is authoritative; card mismatch returns generic error. | § 5.1.1, § 15.2 |
| **2.1** | **Adopted Owner Decisions:** Receptionist dashboard 1A (desk metrics only, no revenue/expenses); Trainer dashboard 1C (assigned metrics only); forced password change 2B (dismissible banner); member password 3A (min 8 chars, rate-limited). | § 5.3, § 7.1 |
| **2.1** | **Member-Wise Workout & Diet Plans:** Scoped to direct member assignments only (`member_workout_plans`, `member_diet_plans`). Dropped master templates. | § 9.2, § 9.3, § 11, § 18 |
| **2.1** | **Offline Sync Admin Lockdown & Fee Dedup:** Restricted `/api/offline/sync` strictly to Admin; staff/members are online-only. Deduplication via `mutation_id` scoped exclusively to `fee_payment_create`. Dropped offline encryption and stale trainer sync resolution. | § 2, § 10, § 11, § 18 |
| **2.1** | **Updated Testing Baseline:** Baseline updated to 284 tests passed / 882 assertions on `main`. Added targeted v2.1 test suites. | Document Control, § 15 |
| **2.1-FINAL** | **Final Polish & Verification:** Added `MigrationRollbackTest` (SQLite :memory: full rollback validation), `ReceptionistPlanRoutesBlockedTest` (complete 14-route plan lockdown), trainer deletion user deactivation, and member synthetic email protection on `/profile`. Updated PRD status to 2.1-FINAL across 436 tests; marked `warmup.sql` sync as pending and deferred unimplemented items (role-routed notifications, automatic temp-password login flagging, client JS offline suppression) alongside dropped scope. | All Sections |
