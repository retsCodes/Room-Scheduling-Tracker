# Room Scheduling Tracker

A fully functioning room scheduling tracker in **object-oriented PHP** (no framework, plain PDO), built from the database in `RST_DB.xlsx`.

Book rooms, see who's using a room right now on a floor map, check availability, and manage recurring schedules. Overlapping bookings are allowed - an admin confirms which one goes ahead.

## What it does

- **Auth & roles** - register / log in with hashed passwords (`password_hash`). New accounts are always students - there is no role choice on the register page. Roles: `admin`, `teacher`, `student`, `student_officer` (Student Officer), `student_mayor` (Student Mayor). The first account on a fresh install becomes admin. **Only admins, teachers, student mayors and student officers can book rooms / make schedules (Add Reserve)** - students log in only to check schedules (read-only; booking buttons are hidden from them and the server rejects their booking requests). Admins manage maps, rooms and users. Old roles `officer` / `mayor` were renamed to `student_officer` / `student_mayor` and `scheduler` / `viewer` were removed (run `database/migrations/005_rename_student_roles.sql` once on an existing database).
- **Admin confirmation** - every schedule has an admin confirmation (`admin_confirmed` on tblSchedules; run `database/migrations/001_add_admin_confirmed.sql` once on an existing database). Schedules stay active without confirmation. Overlapping bookings are never blocked: both stay active, and an admin confirms one (green light) from the schedule page - confirming one does not delete the other. Availability, the room list, room details and the dashboard all show each booking's confirmation state (✓ Admin confirmed / Awaiting confirmation), and rooms with bookings can still be booked.
- **Sections** - each schedule can carry an optional section (e.g. BSIT-1A), typed in on the schedule form. It shows as a blue pill right next to the title in the Schedules list (same pill design as the Active badge); a long title truncates with … while the section pill stays visible. The Schedules page has a Section filter built from the sections already in use. Stored in `tblSchedules.section` (run `database/migrations/004_add_section_to_schedules.sql` once on an existing database).
- **Schedule organizers** - an admin (in admin view) can set an optional organizer name as plain text and/or pick one or more existing accounts as organizers, from any account that can book (admins, teachers, student officers, student mayors). Both are optional and can be combined; the text name is the one shown as the organizer everywhere (list, details, room page, history), and when a text name is set the organizer accounts are listed under it. A listed organizer account can edit the schedule just like its creator can. Stored in `tblSchedules.organizer_text` and `tblScheduleOrganizers` (run `database/migrations/006_add_schedule_organizers.sql` once on an existing database). The accounts picker is a search box with a dropdown — picked accounts become removable tags. The admin's user view shows the schedules that user handles (created by them, or listed as an organizer), and each user's own profile has a "Schedules you handle" section with the same list.
- **Bulk schedule uploads** - an admin or teacher uploads a faculty loading form (`.xlsx`) and the system converts it into weekly lecture schedules: the timetable grid (TIME + MON–SAT columns, cells like "COMP FUND - SLAB2") gives subject, days, time and room, and the summary table below it gives the subject code, section and description. Credit hours and all other columns are ignored. Upload → preview (what will be created and what was skipped, with reasons) → confirm. A blank template in the same layout can be downloaded from the upload page (`GET /batches/template`, "Download blank template") and filled in instead of reusing an old form. `BulkUploadTemplate::buildSample()` builds a filled-in sample file in the same layout (instructor, effectivity date, class blocks, summary rows) for trying the upload with fresh data. The reader needs no php_zip extension — it uses ZipArchive when present and a pure-PHP zip reader otherwise, so it works on XAMPP builds without ZipArchive (the template download builds its .xlsx the same way). Sections come from the summary table, in the summary's own order: a subject listed twice (e.g. ITE6101 as IT11B1 then IT11G1) gets its sections assigned to its schedules in that order, and a class that changes rooms mid-session shares one section. The reader is forgiving about how the file is typed: room names match ignoring case, spacing, dashes and a leading "Room" (so "301" finds "Room 301", "slab3" finds "SLAB 3"), a small typo in a room or subject name is accepted when one room/subject is clearly the closest ("SLABE3" → "SLAB 3"), a room written as "SLAB - 3" works, and times accept "7am", "07:00:00", "12:00 noon" and "07.30am" as well as "07:00am". A difference that is only in the digits ("1301" vs "301", "SLAB 2" vs "SLAB 3") is treated as a different room, never a typo. If a teacher uploads their own load they are the organizer (the file's instructor cell is ignored); an admin uploading someone else's load uses the file's instructor name as the organizer text, and the matching account, if one exists, is listed as an organizer. Every schedule from one file is grouped as one batch (`tblScheduleBatches` + `tblSchedules.batch_id`): the group page lists its schedules with per-schedule edit, add (new schedule in the group), remove from the group (keeps the schedule), and delete the entire group. Schedules start on the file's effectivity date, open-ended. Rows whose room does not exist yet are not blockers: the preview shows a "Rooms not found" error naming each missing room and how many rows it affects, the other rows still create, and each skipped row can be given an existing room right in the preview ("Use room instead"). Skipped rows are kept on the batch (`tblScheduleBatches.skipped_json`, run `database/migrations/008_add_skipped_to_batches.sql` once on an existing database) and the group page has a "Retry skipped rows" button — create the missing rooms, then retry, and the rows whose room now exists are added to the group. Until migration 008 runs, skipped rows are simply not stored and the upload still works (run `database/migrations/007_add_schedule_batches.sql` once on an existing database). An admin can confirm a whole group at once instead of opening each schedule: the upload preview has a "Confirm all schedules in this group" checkbox (admin view only, checked at confirm time), and the group page has a "Confirm all (N)" button for the schedules still waiting — both only confirm what is unconfirmed, and a teacher's forged checkbox is ignored. The group itself can be edited too: an admin's **Edit group** button (on the group page) opens a form with the instructor name text and the same search + tag picker the single schedule form uses — saving applies the new name and organizer accounts to every schedule in the group at once (the creator of each schedule is left alone), and accounts that were newly added get one notification about it; a forged account id (e.g. a plain student) is dropped.
- **Confirmations** - deletes, cancels and discards ask in a Bootstrap modal ("Are you sure?") instead of the browser's own dialog.
- **Map editor** - the Room Properties panel has a Shape selector (rectangle / polygon, converted from the room's current bounds) and a Discard changes button that restores the last saved layout. Polygons are fully editable: drag the white corner dots to reshape them, change Width / Height to scale them, or use + Add corner to add a point on the longest edge. Old path-shaped rooms cannot be dragged until converted - select one and hit Convert to polygon. The add-room tool is now ▣ (blue) so it can't be mistaken for zoom-in ＋. A room can also be turned into a decoration instead of a room: select it and hit **Convert to decoration** — the room is removed and a solid grey labelled box takes its place at the same position and size (the CR treatment), so it shows on the map without being a bookable room or an "unavailable" one; the new box is selected so its label and colour can be tweaked right away, and Discard undoes it before saving.
- **Rooms list (visual, not tables)** - week strip (Sun–Sat with the selected day highlighted), filter bar (time, room search, floor, status, teacher/mayor search, Recent Filters), rooms grouped by floor as cards showing live status (AVAILABLE / CONFIRMED / RESERVED / UNAVAILABLE), booking time and who booked it. Click a card to open the room.
- **Room details (visual)** - big status badge, room info, today's timeline, today's and upcoming bookings as cards, and **＋ Add Reserve** shown only to admins, teachers, class mayors and org officers.
- **One login for everyone** - a single login page (`/login`) accepts every role, admins included. Old links `/login/admin` and `/login/student` redirect to it. Admins log in and see the user side first, like everyone else.
- **Two different sides** - the user side is friendly and visual: a full-width web header (menu button, brand, date) with a sidebar that stays hidden until you tap the menu button - it slides in and pushes the content over to make room, plus the dashboard with stat cards and the live map, the room cards, the timeline. An admin on the user side sees exactly what a teacher sees: they can book rooms and make schedules, but no admin controls appear (no Edit map, Edit room, + New room, map editor link, or schedule confirmation) - those only show in admin view. The admin side is for managing: a **Switch to Admin** button at the bottom of the user sidebar opens the dark admin side (`/admin`) with its own dashboard — stat cards (awaiting confirmation, free/occupied now, bookings today and this week, upload groups waiting, users, rooms), Today's schedule, the awaiting-confirmation queue with a working per-row Confirm button and a Confirm all button, recent bulk uploads with their waiting counts, and recently added schedules — a dark sidebar (Dashboard, Maps, Rooms, Schedules, Schedule History, User List) that stays hidden the same way - ☰ in the top bar opens it and the same button closes it (there is no close button inside the sidebar) - and the admin-only pages (User List, map/room forms, map editor) all use that admin layout. The admin top bar spans the full width above the sidebar, like the user header, so opening the sidebar never moves it, and the admin sidebar is compact enough to fit without scrolling. While on the admin side, the shared pages (rooms, schedules, maps) stay in the admin layout too; **Back to user view** returns to the user dashboard. The user side hides admin-level details (room shapes, raw recurrence codes like `one_time` - shown as "One time", "Weekly" and so on), and the campus map page is just the map - no room table under it.
- **Map decorations** - in the map editor, the ▭ and T tools add blank coloured boxes and text labels for designing the map (hallways, ground areas, building names). Boxes can be dragged, resized from the corner dot, recoloured and labelled; texts can be dragged and restyled (size, colour). They save with the layout and show on the public map too. Stored as JSON in `tblMaps.decorations` (run `database/migrations/002_add_map_decorations_and_room_image.sql` once on an existing database).
- **Notifications** - a 🔔 bell in the header (user and admin sides) shows how many unread notifications the signed-in user has, and `/notifications` lists them newest first — opening one marks it read and takes you to the schedule or group it is about, and "Mark all as read" clears the rest. Instructors (a schedule's creator and its listed organizer accounts) are told when their schedule is confirmed or unconfirmed, cancelled, edited (with what changed: room, time, days, dates, section), deleted, or has a change like a move/skip (with the old and new date, room and time) or a cancelled/restored occurrence. Admins are told when someone else creates a schedule (one summary per bulk upload — "9 new schedule(s) awaiting confirmation" — not one per schedule), edits, cancels or deletes one, and when skipped rows are retried into a group. A bulk confirm tells each organizer how many of their own schedules in the group were confirmed. Notifications live in `tblNotifications` (run `database/migrations/009_add_notifications_table.sql` once on an existing database); until it runs, the bell shows 0 and schedule actions work normally.
- **Helpdesk** - anyone who can make schedules (admins, teachers, student officers, student mayors — plain students cannot) can message the admins from inside the system (`/helpdesk`, 💬 Helpdesk in the sidebar). A message is a ticket: subject + message, with replies under it in a thread. Every new message and every reply notifies the other side through the bell — admins are notified of new messages and of replies from the sender, and the sender is notified when an admin replies. Admins see every ticket, with an "Awaiting reply" badge on the ones still waiting on them and a count badge on their sidebar Helpdesk link; everyone else sees only their own tickets, with an "Answered" badge when an admin has replied. Tickets can be closed and reopened (replying to a closed ticket reopens it). Tickets and replies live in `tblHelpdeskTickets` and `tblHelpdeskReplies` (run `database/migrations/010_add_helpdesk_tables.sql` once on an existing database); until it runs, the Helpdesk pages show a "not set up yet" message instead of crashing, and backups skip the two tables (an older backup without them restores fine and the tickets come back empty).
- **Room photos** - an admin can add a photo of what a room looks like on the room form (JPG/PNG/GIF/WebP, under 2 MB). It shows on the room details page and as a thumbnail on the room cards; without a photo, admins see a "No photo yet" box with an Add a photo link. Stored in `uploads/rooms/` as `room_{id}.{ext}` (`room_image` on tblRooms, same migration 002 as above).
- **Home page = login, then the user dashboard** - opening the app sends guests straight to the login page; logged-in users land on the dashboard: four stat cards (Rooms, Free right now, Occupied now, Bookings today), floor tabs that switch the map right there, the interactive floor map with live room status (green available, red occupied now, amber reserved later today, grey unavailable), and a side panel with the selected room's details, legend and quick search. Click a room to open its details page; hovering previews it in the side panel with today's bookings.
- **Interactive map** - rooms animate on hover/select, busy rooms pulse, floor tabs and quick search filter live, and each room page has a timeline view of today's bookings (Figma Room Details).
- **Admin map editor** - `/maps/{id}/editor`: drag rooms to move them, drag the white corner dot to resize rectangles, drag a polygon's corner dots to reshape it, edit name/position/size/description/status in the Room Properties panel and watch the map redesign live, then Save Changes. EXPORT downloads the map + rooms as JSON; IMPORT uploads a JSON export back in (matched by room id, then name - nothing is deleted). Toolbar has back, select/add-room tools, zoom +/− and fullscreen; legend sits under the map.
- **Web header + hidden sidebar (user side)** - a white header spans the full width of the page: ☰ menu button, brand, and today's date. The sidebar stays hidden so the map and content get the full width; tap ☰ and it slides in, pushing the page content over to make room, and it remembers your choice. Tap ☰ again, the « button, or Escape to hide it again. (On phones it slides over the content instead, with a backdrop to close it.) Your name, role, the Switch to Admin button (admins) and Log out live at the bottom of the sidebar. The menu is categorized: Dashboard, Campus Map (Campus Map, Rooms), Schedule (Schedules, Calendar, Availability, Schedule History), Account (My Profile).
- **Mobile friendly** - below 900px wide, every table turns into stacked cards (one labelled row per field, e.g. Title / Room / Time / Status) instead of squeezing sideways or overflowing the page; grids collapse to one column, stat cards go two-across, and the admin top bar drops its date.
- **Pagination** - every list that can grow is paged at 20 rows a page (10 for the admin dashboard's awaiting list): Schedules, Schedule History, User List, Bulk uploads, Rooms, Notifications, and the dashboard queue. Prev / page numbers / Next keep the current filters (a filtered Schedules page stays filtered across pages), out-of-range and non-numeric pages clamp to the nearest real page, and a list that fits on one page shows no pager at all.
- **Schedule History, not Occurrences** - the old Occurrences page is now called **Schedule History**: every booking, past and present, including cancelled and completed ones, shown by default with no date range set (pick From/To to narrow it down). Schedules shows active schedules by default (pick "All statuses" to see cancelled, archived and finished ones too).
- **Finished schedules** - once a schedule has passed its last date (a one-time schedule's date, or a recurring schedule's end date), it is automatically seen as Finished: it drops off the Schedules page and out of the admin's awaiting-confirmation list, and shows a grey Finished badge wherever it does appear (All statuses, its own page). Open-ended recurring schedules never finish on their own.
- **Room details** - pick any day (prev/next day or the date picker) and see only that day's schedules: Current schedule and instructor at a glance (First schedule on other days), all of that day's schedules with a coloured bar each, and the Timeline View with the same colours: blue = confirmed, yellow = reserved (awaiting confirmation), red = cancelled, green = completed. A gold outline also marks confirmed bookings. The 30-day upcoming list is gone - "View all schedules for this room" opens the Schedules page filtered to the room.
- **Cross-floor search** - Quick search on the map searches every floor, not just the one shown. It counts the matches ("3 of 5") and Prev / Next jump to each one, switching floors when the next match is on another floor and selecting the room there.
- **Profile** - `/profile`: avatar with Change Picture, editable username/email/section/organization/phone, password change, and Delete Account (admin accounts cannot be deleted). Roles can only be changed by an admin on the User List.
- **User List** - admins see every account with View and Edit actions; the table shows each person's profile picture in a Picture column (a silhouette when they have not set one), and the View page shows the picture large at the top. Filters above the table narrow it by search (username or email), role, section and organization — the dropdowns list only the sections and organizations already in use, and the filters survive page changes. Admin accounts cannot be deleted, from the User List or from their own profile.
- **Backup & Restore** - admin only, under **Backup** in the admin sidebar: **Download backup** saves the whole database (users, maps, rooms, schedules, bulk groups, exceptions, occurrences, organizer links, notifications) as one `.json` file; **Restore backup** uploads one and replaces everything with it, in a single transaction, so a bad file changes nothing. Restore needs the confirmation checkbox ticked. Sessions are not in a backup, so you stay logged in through a restore. Room and profile photos are files under `uploads/`, not database rows, so copy that folder too if the photos matter.
- **Calendar** - month grid with today highlighted and bookings as coloured pills (click one to open the schedule).
- **Floor maps** - CRUD for maps (`tblMaps`: name, floor, width/height, background image, status). There is no maps list page: Campus Map goes straight to the map UI (the first active map). The map's info is viewed and changed on its Edit map page, which also has a **+ New map** button and a link to the map editor; the editor is where rooms get added (**+ Add room** lives there, not on the map UI page). Each map renders as an interactive SVG: rooms are drawn from their `shape_data` JSON (rectangle / polygon / path) and coloured green/red by whether they are free or busy right now. The setup ships with all three floors already drawn (35 rooms): Floor 1 has GROUND plus ROOM 101-103, 105-107, 110-111, SLAB 1 and SLAB 3; Floor 2 has the Library, Room 201-210, 214-215, Science Lab and Technical plus the 9 CRs as solid grey decoration boxes; Floor 3 has the Auditorium, HM Room, Linux, NLAB, Room 301-302 and SLAB 2, 4 and 5. The seed files (`database/seed.sql`, `database/sqlite_seed.sql`) carry them, and the same three maps are kept as import files in `database/maps/` (`floor-1-map.json`, `floor-2-map.json`, `floor-3-map.json`) for the editor's IMPORT.
- **Rooms** - CRUD for rooms (`tblRooms`), with shape JSON, description and `active` / `unavailable` status.
- **Schedules** - CRUD with recurrence: `one_time`, `daily`, `weekly` (pick weekdays, 1=Mon…7=Sun via `tblScheduleDays`), `monthly`. Saving a schedule materialises its occurrences in `tblScheduleOccurrences`. Overlapping bookings are allowed and flagged instead of blocked (back-to-back still never counts as a conflict). The Schedules table uses a fixed layout with set column widths (Title, Room, Recurrence, Dates, Time, Organizer, Status, Confirmed) so all eight columns fit the page instead of overflowing sideways; cells are vertically centred, dates and times stay on one line (weekly rows show just the days, e.g. "Mon, Wed, Fri", and times read "1:00–2:30 PM"), long titles and organizer names truncate with an ellipsis (full text on hover), the section pill always stays inline beside the title, and the header sticks under the app header while scrolling.
- **Conflict detection** - before a schedule is saved, every date in the series is checked against existing occurrences. Overlapping bookings are rejected; back-to-back bookings (one ends at 10:00, the next starts at 10:00) are allowed.
- **Exceptions** - skip, move or modify occurrences of a recurring series (`tblScheduleExceptions`), e.g. skip Nov 9 for maintenance. Add as many as you need in one go ("Add another exception") and save them all at once; each made exception can be removed again from the Exceptions list, which puts the original occurrence back. Occurrences are regenerated whenever exceptions are added or removed.
- **Schedule History** - every occurrence (all of them by default, or by date range), cancel / restore / complete individual occurrences.
- **Availability checker** - pick a date + time slot and see every free room (optionally on one map).
- **Calendar** - month view built from occurrences, with room filter.
- **Dashboard** - the user landing page: stat cards, floor tabs, the interactive map and the room side panel. Room/free-busy status right now and today's bookings live on the map and in the panel. Admins have their own dashboard at `/admin` (see "Two different sides" above).
- **Room timeline** - room details always show the day timeline (7 AM - 7 PM, zoom, presets, drag to zoom, now-line), even when nothing is booked today - the track is empty and the note says the room is free all day.
- **Sample data** - `php database/seed_sample.php` (from the project root) fills a seeded database with the system at its fullest, without touching the maps or rooms: 9 people with real names (4 instructors, 2 students, an org officer, a student mayor, a second admin — all log in with `password123`), 35 schedules from Dec 4, 2026 to Jan 29, 2027 (weekly, daily, monthly and one-time, across rooms 101-103 and 201-202, with sections, organizer text and accounts, 9 still awaiting confirmation, 1 cancelled, 1 archived), 5 bulk upload groups (ABANILLA with 5 schedules, REYES with 3 still waiting, LIM with 2 plus a skipped row waiting on a room that does not exist yet, GARCIA with 4 half-confirmed so the group Confirm all button has work, SANTOS with 3 and maria.santos listed as an organizer account), moved / skipped / modified exceptions, 3 cancelled occurrences, and 13 notifications covering every kind the bell can show (created, confirmed, edited, cancelled, moved, deleted, and bulk-upload summaries) so each role sees something in its inbox. It is safe to run again — every section checks what is already there and only adds the missing pieces. It also writes `database/sample_data.sql` (the same rows as MySQL INSERTs, one statement each) for importing on a database the script cannot reach. It needs migrations 004, 006, 007, 008 and 009 for the full showcase and says so if any is missing.

## Database - exactly as supplied

Source: `RST_DB.xlsx` (data dictionary, one sheet). The schema in `database/rst_db.sql` matches it table-for-table, column-for-column - nothing renamed:

| Table | Purpose |
|---|---|
| `tblUsers` | `user_id`, `username`, `email`, `password_hash`, `profile_img`, `role`, `section`, `org_name`, `phone_number` |
| `tblMaps` | `map_id`, `map_name`, `floor_number`, `map_width`, `map_height`, `background_image`, `map_status`, `created_at`, `updated_at` |
| `tblRooms` | `room_id`, `map_id` (FK), `room_name`, `shape_type`, `shape_data` (JSON), `room_description`, `room_status`, `created_at`, `updated_at` |
| `tblSchedules` | `schedule_id`, `organizer_id` (FK), `room_id` (FK), `schedule_title`, `schedule_description`, `recurrence_type`, `start_date`, `end_date`, `start_time`, `end_time`, `schedule_status`, `admin_confirmed`, `created_at`, `updated_at` |
| `tblScheduleDays` | `schedule_day_id`, `schedule_id` (FK), `day_of_week` (1=Mon…7=Sun) |
| `tblScheduleExceptions` | `exception_id`, `schedule_id` (FK), `original_date`, `exception_type`, `new_date`, `new_room_id` (FK), `new_start_time`, `new_end_time`, `exception_reason`, `created_by` (FK), `created_at` |
| `tblScheduleOccurrences` | `occurrence_id`, `schedule_id` (FK), `occurrence_date`, `room_id` (FK), `start_time`, `end_time`, `occurrence_status` |

## Project layout

```
index.php                    # front controller + router (project root)
config/config.php            # env-based config (.env loader included)
database/
  rst_db.sql                 # MySQL schema (from RST_DB.xlsx)
  seed.sql                   # demo data (see below)
  sqlite_schema.sql          # SQLite equivalent, for a quick local demo
assets/css/style.css         # plain CSS, no build step
assets/js/app.js             # weekday toggle + delete confirms (optional)
core/
  Database.php               # PDO singleton (MySQL + SQLite)
  Auth.php                   # session auth + role checks
  helpers.php                # esc(), flash(), csrf, redirect, …
models/                      # User, Map, Room, Schedule,
                             #   ScheduleOccurrence, ScheduleException
services/
  RecurrenceService.php      # expands a series into occurrences
  AvailabilityService.php    # overlap / free-room checks
controllers/                 # Auth, Dashboard, Map, Room, Schedule,
                             #   Occurrence, Availability, User
views/                       # PHP templates (layouts + one folder per area)
uploads/profiles/  uploads/maps/   # user uploads (git-ignored)
```
There is no `app/` folder - this is a plain web PHP project: drop the
folder into `htdocs` (XAMPP) and it runs from the project root.

## Setup (MySQL - recommended)

Requirements: PHP 8.1+ with `pdo_mysql`, MySQL 8 / MariaDB 10.4+.

```bash
# 1. Create the database
mysql -u root -p < database/rst_db.sql

# 2. Demo data (optional)
mysql -u root -p rst_db < database/seed.sql

# 3. Configure
cp .env.example .env
# edit .env: DB_HOST, DB_NAME=rst_db, DB_USER, DB_PASS

# 4. Run from the project root (or drop the folder into htdocs for XAMPP)
php -S localhost:8000
# open http://localhost:8000
```

Demo logins after `seed.sql` (password for all three: **`password123`** - change them before going live):

| Username | Email | Role | Can book? |
|---|---|---|---|
| `admin` | admin@example.com | admin | Yes |
| `jdoe` | jdoe@example.com | teacher | Yes |
| `officer` | officer@example.com | student officer | Yes |
| `mayor` | mayor@example.com | student mayor, BSIT-1A | Yes |
| `ana` | ana@example.com | student, BSIT-1A | No - views only |

## Folder name / XAMPP - it just works

The project folder can be called anything - `room-scheduling-tracker`,
`Room-Scheduling-Tracker`, `my-app`, whatever you rename it to in `htdocs`.
No folder name is written anywhere in the code: every link, redirect and
stylesheet/script URL goes through `url()` in `core/helpers.php`, which
detects the folder from the running script (`base_path()`), and the router
in `index.php` strips that same prefix before matching routes. If you ever
need to force it, set `APP_URL=http://localhost/MyFolder` in `.env`.

Clean URLs (`/login`, `/schedules`, …) are handled by `.htaccess`
at the project root (Apache `mod_rewrite`, on by default in XAMPP).
If the design (CSS) is not showing, or pages 404 in XAMPP, check these:
1. Open the project through the folder URL, e.g.
   `http://localhost/Room-Scheduling-Tracker/login` - not `http://localhost/login`.
2. In XAMPP `httpd.conf`, `mod_rewrite` must be loaded and `AllowOverride All`
   set for `htdocs` (both are defaults). Without rewrite, the app still works
   with URLs like `http://localhost/Room-Scheduling-Tracker/index.php/schedules`.
3. Hard-refresh the browser (Ctrl+F5) so a cached unstyled page is replaced.

Seed data also includes: Main Building Floor 1 + Floor 2, Rooms 101–103 / 201–202, a weekly IT Department Meeting (Mondays 09:00–10:30, Room 101), a BSIT-1A lecture (Mon/Wed/Fri 13:00–14:30, Room 102), a one-time CSS org meeting, and a skipped occurrence on 2026-11-09 - the examples from the spreadsheet.

## Quick demo without MySQL (SQLite)

```bash
cp .env.example .env
# in .env set: DB_DRIVER=sqlite  DB_PATH=storage/rst.db
sqlite3 storage/rst.db < database/sqlite_schema.sql
php -S localhost:8000
# register the first account - it becomes the admin
```

## How the tricky parts work

- **Recurrence** (`RecurrenceService::generate`): one_time = start date only; daily = every day; weekly = only the weekdays in `tblScheduleDays`; monthly = same day-of-month. Open-ended series (no `end_date`) are capped at 90 days per generation. Exceptions are applied while generating: `skipped` writes a cancelled occurrence, `moved`/`modified` writes a cancelled original plus the replacement.
- **Conflicts** (`AvailabilityService`): an overlap is `existing.start < requested.end AND existing.end > requested.start`, ignoring cancelled occurrences. The check runs over the whole expanded series before insert, inside a transaction with occurrence generation.
- **Floor map**: `Room::shapeToSvg()` turns `shape_data` into `<rect>` / `<polygon>` / `<path>`. Coordinates are map-relative (map is 1200×800 in the seed data).

## Security notes

- All queries use PDO prepared statements; passwords are hashed, never stored plain.
- Forms carry a CSRF token; destructive actions are POST-only with a confirm step.
- Output is escaped with `htmlspecialchars` via `e()`.
- `.env` (real credentials) is git-ignored; only `.env.example` is committed.

## Deploying to Vercel + TiDB Cloud (free, auto-deploys from GitHub)

- **Vercel** hosts the app: connect the GitHub repo, and every push to `main` redeploys it. PHP runs through the community `vercel-php` runtime (see `vercel.json` + `api/index.php`); static files under `assets/` are served directly.
- **TiDB Cloud Starter** is the database (free, MySQL-compatible, no card). Create a cluster, make a database, and import `database/rst_db.sql` then `database/seed.sql`. Run `database/migrations/003_add_sessions_table.sql` on an existing database.
- **Environment variables on Vercel:** `DB_DRIVER=mysql`, `DB_HOST`, `DB_PORT=4000`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_SSL_CA=config/cacert.pem` (TLS is required by TiDB), `APP_URL` set to the Vercel domain.
- **Sessions** live in `tblSessions` whenever that table exists, because file sessions do not survive across Vercel's serverless invocations. Without the table the app falls back to file sessions (XAMPP behaviour).
- **Uploads** (room photos, avatars) go to Vercel Blob when a Blob store is linked to the project (`BLOB_READ_WRITE_TOKEN` is injected automatically); otherwise they save under `uploads/` as usual.
- **Database migrations:** `001_add_admin_confirmed.sql`, `002_add_map_decorations_and_room_image.sql`, `003_add_sessions_table.sql`, `004_add_section_to_schedules.sql`, `005_rename_student_roles.sql`, `006_add_schedule_organizers.sql`, `007_add_schedule_batches.sql`, `008_add_skipped_to_batches.sql` - run once each on an existing database; fresh installs already have all eight in `rst_db.sql`.

## License

MIT - do what you want with it, school project friendly.
