# Authentication & API Authorization

## Overview

This contribution adds role-based API authorization to the Disaster
Resource Management System. It builds on the project's existing Laravel
authentication flow and uses Laravel Sanctum to protect authenticated
API routes.

The work introduces a centralized permission configuration, a
permission-checking middleware, and helper methods on the `User` model.
Selected API routes use these permissions to restrict access.

> **Scope note:** This README describes the implementation on the
> `sakshi-auth-api` branch. It does not claim that the complete
> application authorization system or end-to-end API testing is
> finished.

## What Was Implemented

-   Added a `UserRole` enum containing the role identifiers used by the
    authorization design.
-   Added a centralized role-to-permission mapping in
    `config/role_permissions.php`.
-   Added `CheckPermission` middleware to check whether the
    authenticated user has the permission required by a route.
-   Registered the middleware alias `permission` in `bootstrap/app.php`.
-   Added `hasRole()` and `hasPermission()` helper methods to the `User`
    model.
-   Applied permission middleware to selected organization, emergency
    request, disaster event, resource, distribution, shelter, volunteer,
    and relief-request routes.
-   Kept the existing login, token, current-user, and logout flow in
    place.

## Authorization Flow

1.  A user signs in through the existing login endpoint.
2.  The application returns a Sanctum API token.
3.  The client sends the token in the `Authorization: Bearer <token>`
    header when calling protected endpoints.
4.  Laravel Sanctum authenticates the request.
5.  The `permission` middleware checks whether the authenticated user
    has the permission required by the route.
6.  If the permission is missing, the middleware returns a
    `403 Forbidden` response. Requests without valid authentication are
    rejected by the authentication middleware with an unauthenticated
    response.

## Roles and Permissions

The permission mapping is maintained in `config/role_permissions.php`.

The role identifiers represented in the authorization design include:

-   `admin`
-   `government`
-   `ngo`
-   `hospital`
-   `volunteer`
-   `affected_person`

The configured permissions include:

  -----------------------------------------------------------------------
  Role                                Configured permissions
  ----------------------------------- -----------------------------------
  Admin                               Manage users, approve volunteers,
                                      view requests, update request
                                      status, manage shelters, manage
                                      resources, manage relief
                                      activities, view assigned tasks,
                                      update task progress, create
                                      requests, view own requests, manage
                                      organizations, manage disaster
                                      events

  Government                          View requests, update request
                                      status, manage shelters, manage
                                      resources, manage disaster events

  NGO                                 View requests, manage resources,
                                      manage relief activities, approve
                                      volunteers

  Hospital                            View relevant requests, update
                                      medical status

  Volunteer                           View assigned tasks, update task
                                      progress

  Affected person                     Create requests, view own requests
  -----------------------------------------------------------------------

The middleware resolves organization users through their linked
organization type before checking the configured permissions.

## Files Added or Modified

  ----------------------------------------------------------------------------------
  File                                           Change
  ---------------------------------------------- -----------------------------------
  `app/Enums/UserRole.php`                       Added role enum values

  `config/role_permissions.php`                  Added centralized role-permission
                                                 mapping

  `app/Http/Middleware/CheckPermission.php`      Added permission-checking
                                                 middleware

  `app/Models/User.php`                          Added `hasRole()` and
                                                 `hasPermission()` helpers

  `bootstrap/app.php`                            Registered the `permission`
                                                 middleware alias

  `routes/api.php`                               Added permission middleware to
                                                 selected API routes

  `tests/Authorization/RolePermissionTest.php`   Added a standalone test for the
                                                 role-permission configuration
  ----------------------------------------------------------------------------------

## Route Protection Summary

The following route groups have authorization middleware applied in the
current implementation:

  -----------------------------------------------------------------------
  API route area                      Protection applied
  ----------------------------------- -----------------------------------
  Organization volunteer assignment   `auth:sanctum` and
                                      `approve_volunteers`

  Organization resource operations    `auth:sanctum` and
                                      `manage_resources`

  Organization shelter occupancy      `auth:sanctum` and
  update                              `manage_shelters`

  Organization distributions          `auth:sanctum` and
                                      `manage_relief_activities`

  Organization management             `auth:sanctum` and
  create/update                       `manage_organizations`

  Emergency request list/details      `auth:sanctum` and `view_requests`

  Emergency request status update     `auth:sanctum` and
                                      `update_request_status`

  Disaster event create/update/delete `auth:sanctum` and
                                      `manage_disaster_events`

  Resource create/update              `auth:sanctum` and
                                      `manage_resources`

  Distribution creation               `auth:sanctum` and
                                      `manage_relief_activities`

  Shelter create/update               `auth:sanctum` and
                                      `manage_shelters`

  Volunteer update/approval           `auth:sanctum` and
                                      `approve_volunteers`

  Relief request list/details         `auth:sanctum`

  Relief request status update        `auth:sanctum` and
                                      `update_request_status`
  -----------------------------------------------------------------------

Some read and submission endpoints remain public in the current route
configuration, including selected organization, disaster event, incident
report, resource, distribution, shelter, volunteer registration,
emergency request submission/tracking, and relief request endpoints.
Their public access should be confirmed as an intentional project
requirement before production deployment.

## Checks Completed

The following implementation checks were reported as completed:

-   PHP syntax checks for the relevant authorization, configuration, and
    route files.
-   The standalone role-permission configuration test reported **10
    passed, 0 failed**.
-   Laravel route listing confirmed that the routes were registered and
    showed the configured middleware.
-   Changes were committed and pushed to the `sakshi-auth-api` branch.

These checks confirm syntax, permission-mapping behavior covered by the
standalone test, route registration, and successful Git branch
publishing. They do **not** prove that every protected endpoint has been
successfully exercised through HTTP requests.

## Postman Testing Checklist --- Pending

The following is a test plan, not a record of completed Postman tests.
Run these checks with suitable test accounts and valid request data:

1.  Sign in with valid credentials and confirm that a token is returned.
2.  Call the current-user endpoint with a valid token.
3.  Call a protected endpoint without a token and confirm that access is
    rejected.
4.  Call a protected endpoint with an invalid or revoked token and
    confirm that access is rejected.
5.  Call a permission-protected endpoint using a role that has the
    required permission and confirm the expected successful response.
6.  Call the same endpoint using a role without the required permission
    and confirm a `403 Forbidden` response.
7.  Call the logout endpoint with a valid token and verify that the
    token can no longer be used.
8.  Check the public endpoints to confirm that their access matches the
    team's intended policy.

Record actual results separately after the tests have been run. Do not
mark these checks as passed based only on route registration or the
standalone configuration test.

## Known Limitations and Follow-up Review

The following items were not established as complete by the checks
described above and need review or testing:

-   **Database role compatibility:** Existing migrations were previously
    observed to define user roles as `admin` and `organization`, while
    organization types are stored separately. The enum also includes
    `government`, `ngo`, `hospital`, `volunteer`, and `affected_person`.
    Confirm the actual database schema and account model before using
    these as direct `users.role` values.
-   **Rescue agency:** The existing organization type includes
    `rescue_agency`, but a corresponding permission mapping was not
    confirmed.
-   **Hospital access:** The configured hospital permission
    `view_relevant_requests` does not match the `view_requests`
    permission used by the general emergency-request listing route.
    Hospital-specific access and request filtering need review.
-   **Organization-level data isolation:** Verify that every
    organization operation restricts records to the authenticated user's
    organization. In particular, review volunteer assignment and any
    record lookup that may accept an ID without an organization
    ownership constraint.
-   **Public endpoint policy:** Confirm with the team which read,
    registration, and submission endpoints should be publicly
    accessible.
-   **End-to-end authorization:** Postman tests for real
    `401`/`403`/success responses, token revocation, and role-specific
    access remain pending unless separately completed and documented.
-   **Permission coverage:** Review all API routes to ensure that each
    route has the intended authentication and permission requirements.
    The current implementation protects selected routes; it should not
    be interpreted as a complete security audit.

## Git Branch

-   **Branch:** `sakshi-auth-api`
-   **Commit:** `07952fd`
-   **Commit message:** `Implement role-based API authorization`

The changes were pushed to the feature branch. They do not change `main`
unless and until the branch is reviewed and merged through a pull
request.
