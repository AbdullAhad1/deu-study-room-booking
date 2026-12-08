# Acceptance tests

Tester: Mojumdar Saidul Islam · Date: ________

How to run: start the app (see the main README), sign in, and do each test in the browser. Write **Pass** or **Fail** in the Result column. If a test fails, describe what happened in Notes.

Accounts: student `20241234` / `deu1234!` · staff `admin` / `admin1234!`

| ID | User story | Steps | Expected result | Result | Notes |
|---|---|---|---|---|---|
| AT-1 | US-1 See free rooms | Sign in as student. Open Home. Click 1F–5F. | Each floor plan shows rooms in green, amber or red, with counts at the top. | | |
| AT-2 | US-2 Search rooms | Open Book Room. Pick tomorrow, 13:00–15:00, group 1–4. | Only rooms with up to 4 seats show. Booked rooms say when they are taken. | | |
| AT-3 | US-3 Book a room | Select a free room. Enter a purpose. Tick the rules box. Click Book. | My Bookings shows the new booking as Upcoming. | | |
| AT-4 | US-3 No double booking | Try to book the same room and time again as another student. | Error: "This room is already booked from … to …". | | |
| AT-5 | US-3 Capacity limit | Book a 4-seat room and enter 4 other student IDs. | Error: the room seats 4 and the group has 5. | | |
| AT-6 | US-3 Daily limit | Book 3 h, then 2 h, then 30 min more on the same day. | The third booking is refused: daily limit is 5 h. | | |
| AT-7 | US-4 Check-in window | On a booking starting within 10 minutes, open My Bookings. | A Check in button appears. After the click, the status is In use. | | |
| AT-8 | US-5 Extend | On an In use booking, click +30 min. | The end time moves 30 minutes later. | | |
| AT-9 | US-5 Cancel | On an Upcoming booking, click Cancel and confirm. | The booking moves to the Cancelled tab and the room is free again. | | |
| AT-10 | US-6 Check out early | On an In use booking, click Check out. | The booking is Completed and the room shows free on the dashboard. | | |
| AT-11 | US-7 Notices | Open Notice & Rules. Search "Wi-Fi". Click a category. | Matching notices show. Clicking a notice opens its full text. | | |
| AT-12 | US-9 Admin overview | Sign in as admin. Open Admin. | Overview shows bookings today, utilisation, rooms in use, hourly chart. | | |
| AT-13 | US-10 Staff cancel | Admin → Bookings. Cancel a reserved booking with a reason. | The student's My Bookings says it was cancelled by the office. The reason is in the Activity log. | | |
| AT-14 | US-12 Lift suspension | Admin → Students. Click Lift suspension on a suspended student. | Status changes to Active. The action is in the Activity log. | | |
| AT-15 | Security: admin lock | Sign in as student. Type `/admin.php` in the address bar. | Sent back to Home with "That page is for study room staff only". | | |

**Summary:** ____ of 15 passed.
