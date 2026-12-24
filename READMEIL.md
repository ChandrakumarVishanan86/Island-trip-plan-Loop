# Island Loop

**Sri Lanka, in full 3D.** Island Loop is a trip planner for Sri Lanka. Tap pins on an interactive 3D map to build a route, get live cost estimates, and book stays, airport transfers, insurance and guides.

## Features

- **Interactive 3D map** of the island (Three.js), with pins for each destination and a route loop
- **Trip planner** with stops, day counts and a running estimate in rupees
- **Stay tiers** from guesthouses to resorts, plus add-ons: airport pickup, travel insurance and a private guide
- **Saved trips and itineraries**, printable and shareable
- **Favourites, wishlist and reviews** for destinations
- **Booking requests** and a traveller dashboard
- **Weather** for each stop, from the Open-Meteo API
- **Admin panel** for destinations, bookings, users and reviews
- **Newsletter** sign-up

## Tech stack

- PHP with PDO, serving pages and a JSON API under `api/`
- MySQL / MariaDB
- Plain JavaScript and CSS, with no build step
- Three.js, vendored in `assets/vendor/`

## Setup

1. Put the project in a PHP-capable web root, for example `http://localhost/islandloop`.
2. Set your database details as environment variables:
   ```bash
   export ISLANDLOOP_DB_HOST=127.0.0.1
   export ISLANDLOOP_DB_PORT=3306
   export ISLANDLOOP_DB_NAME=islandloop_db
   export ISLANDLOOP_DB_USER=your_user
   export ISLANDLOOP_DB_PASS=your_password
   ```
3. Run the installer, which creates the tables and loads the demo data from `database/islandloop.sql`:
   - Web: open `http://localhost/islandloop/installer.php`
   - CLI: `php installer.php`

   Once installed, the web installer refuses to run again unless you confirm a reset with `?force=1`, which wipes the data back to the demo set.
4. Open `http://localhost/islandloop`.

## Tests

End-to-end flow tests run from the command line and need the app running at `http://localhost/islandloop` (override with `ISLANDLOOP_URL`):

```bash
php tests/flows.php
```

The tests create and then remove their own QA users, trips, bookings, reviews and destinations.

## Project layout

| Path | Contents |
|---|---|
| `index.php`, `dashboard.php`, `itinerary.php`, `login.php`, `register.php` | Pages |
| `api/` | JSON endpoints: destinations, trips, bookings, favourites, reviews, weather, newsletter |
| `admin/` | Admin panel |
| `includes/` | Config, DB connection, helpers, pricing rules and shared layout |
| `assets/` | CSS, JavaScript (including the 3D island view) and vendored Three.js |
| `database/` | SQL schema and demo data, plus the seed builder |
| `tests/` | End-to-end flow tests |

## Notes

- Set the database credentials through environment variables, not in `includes/config.php`.
- Demo data is for local testing only. Change or remove the demo accounts before deploying.

## Author

Chandrakumar Vishnanan ( SLIATE )