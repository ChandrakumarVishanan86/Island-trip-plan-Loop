<div align="center">

# 🏝️ Island Loop

### Sri Lanka, in Full 3D

**Tap pins on an interactive 3D map, build your route, get live cost estimates, and book stays, transfers, insurance and guides, all in one place.**

![PHP](https://img.shields.io/badge/PHP-777BB4?style=for-the-badge&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-4479A1?style=for-the-badge&logo=mysql&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-F7DF1E?style=for-the-badge&logo=javascript&logoColor=black)
![Three.js](https://img.shields.io/badge/Three.js-000000?style=for-the-badge&logo=threedotjs&logoColor=white)

</div>

---

## ✨ Features

- 🗺️ **Interactive 3D Map**: Explore Sri Lanka in 3D (Three.js) with destination pins and a route loop
- 🧳 **Trip Planner**: Add stops, set day counts, and see a live estimate in rupees
- 🏨 **Stay Tiers**: From guesthouses to resorts
- ➕ **Add-ons**: Airport pickup, travel insurance and a private guide
- 💾 **Saved Trips**: Printable and shareable itineraries
- ❤️ **Favourites & Reviews**: Wishlist and review destinations
- 📩 **Booking Requests**: With a traveller dashboard
- 🌦️ **Live Weather**: For each stop, via the Open-Meteo API
- 🛠️ **Admin Panel**: Manage destinations, bookings, users and reviews
- 📬 **Newsletter**: Sign-up built in

## 🛠️ Tech Stack

| Layer | Technology |
| --- | --- |
| Backend | PHP with PDO, JSON API under `api/` |
| Database | MySQL / MariaDB |
| Frontend | Plain JavaScript and CSS, no build step |
| 3D | Three.js, vendored in `assets/vendor/` |

## 🚀 Setup

1. Put the project in a PHP-capable web root, e.g. `http://localhost/islandloop`
2. Set your database details as environment variables:

​```bash
export ISLANDLOOP_DB_HOST=127.0.0.1
export ISLANDLOOP_DB_PORT=3306
export ISLANDLOOP_DB_NAME=islandloop_db
export ISLANDLOOP_DB_USER=your_user
export ISLANDLOOP_DB_PASS=your_password
​```

3. Run the installer to create the tables and load demo data from `database/islandloop.sql`:
   - Web: open `http://localhost/islandloop/installer.php`
   - CLI: `php installer.php`

> Once installed, the web installer refuses to run again unless you confirm a reset with `?force=1`, which wipes the data back to the demo set.

4. Open `http://localhost/islandloop`

## 🧪 Tests

End-to-end flow tests need the app running at `http://localhost/islandloop` (override with `ISLANDLOOP_URL`):

​```bash
php tests/flows.php
​```

The tests create and then remove their own QA users, trips, bookings, reviews and destinations.

## 📁 Project Layout

| Path | Contents |
| --- | --- |
| `index.php`, `dashboard.php`, `itinerary.php`, `login.php`, `register.php` | Pages |
| `api/` | JSON endpoints: destinations, trips, bookings, favourites, reviews, weather, newsletter |
| `admin/` | Admin panel |
| `includes/` | Config, DB connection, helpers, pricing rules and shared layout |
| `assets/` | CSS, JavaScript (including the 3D island view) and vendored Three.js |
| `database/` | SQL schema and demo data, plus the seed builder |
| `tests/` | End-to-end flow tests |

## 📌 Notes

- Set database credentials through environment variables, not in `includes/config.php`
- Demo data is for local testing only. Change or remove the demo accounts before deploying

---

<div align="center">

### 👨‍💻 Author

**Chandrakumar Vishnanan** · SLIATE

Made with ❤️ in Sri Lanka

</div>
