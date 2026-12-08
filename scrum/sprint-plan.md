# Increments (sprints)

We used incremental development: each increment ended with a working version that the Product Owner demonstrated and reviewed.

## Increment 1: Core booking
- **Goal:** a student can find a free room and book it, and the rules are enforced.
- **Stories:** US-2, US-3
- **Delivered:** database schema, sign-in, Book Room search, booking rules (opening hours, 3-hour limit, 5-hour daily limit, no double booking, room capacity)

## Increment 2: Live building view and booking lifecycle
- **Goal:** students see the building live and manage a booking from check-in to check-out.
- **Stories:** US-1, US-4, US-5, US-6, US-8
- **Delivered:** dashboard with floor plans and live status, My Bookings, check-in window, automatic no-shows and completion, extend, check-out, reschedule, no-show warning

## Increment 3: Communication and administration (v1.1)
- **Goal:** the study room office can run the system without touching the database.
- **Stories:** US-7, US-9, US-10, US-11, US-12, US-13
- **Delivered:** notices, settings and dark mode, admin panel (overview, bookings, rooms, notices, students, activity log), admin lock
- **From the review:** the admin panel had to be locked to staff accounts, so this was fixed before the increment closed

## Increment 4: Quality and hand-off
- **Goal:** prove the rules work and make the project easy to take over.
- **Delivered:** 47 automated tests, GitHub Actions CI, Git repository, setup guides for Windows and macOS, project documentation, presentation
