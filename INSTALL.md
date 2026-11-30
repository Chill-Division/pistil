# Installing PISTIL

PISTIL is a Home Assistant app. It installs from this repository like any other app, and Home Assistant keeps it up to date.

## What you need

- **Home Assistant OS**, or a Supervised install. Those are the ones that run apps. Home Assistant Container and Core can't.
- **A 64-bit box.** A Raspberry Pi 4 or 5, a Home Assistant Green or Yellow, or an x86-64 PC or virtual machine. PISTIL is small (nginx, PHP and one short background job a minute), so it sits happily beside everything else.
- **Your rooms' lights and climate sensors in Home Assistant**, for the daily climate. PISTIL plans grows without them, it just has no climate to show.

Home Assistant has called add-ons "apps" since 2026.2, so on an older Home Assistant read "Add-ons" wherever these steps say "Apps".

## Install it

1. In Home Assistant, go to Settings → Apps and open the app store.
2. Tap the 3-dot menu in the upper-right and choose "Repositories".
3. In the "Add" box, enter `https://github.com/Chill-Division/pistil`, then click "Add" and "Close".
4. You may need to tap the 3-dot menu again and choose "Check for updates". "PISTIL" then shows up under the new repository.
5. Tap it, select "Install", then turn on "Show in sidebar", "Watchdog" and "Auto update", and tap "Start".

PISTIL is in the sidebar once it starts. The app's Documentation tab covers using it, and [WALKTHROUGH.md](WALKTHROUGH.md) shows every page.

## Set it up for your rooms

1. **Settings.** Check what new cultivars and rooms start with (their days, plants per m², reset days and what your fade is called), and the batch ID format.
2. **Rooms.** Add each room with its canopy in square metres and how many days it takes to clean and reset. Pick its light, or set the times its lights come on, and its temperature, humidity, VPD and CO2 sensors.
3. **Cultivars.** Add each cultivar's beats. Days to root clones, vege, flower and dry days, plants per m², extra clones, days of Athena Fade, and extra checkpoints like defoliating on flower day 21. Give it an abbreviation, like CA, for its batch IDs.
4. **Plan a grow.** Pick the room, when it goes in and the cultivars, and split the canopy between them (a cultivar left empty fills the rest). Show the dates to check them, then plan it.
5. **Your dashboard.** Settings in PISTIL has a ready-made card, in Home Assistant's own look or PISTIL's rose. Copy it, then in Home Assistant edit a dashboard, add a card, pick Manual and paste it in.

## Updates

Home Assistant offers each new version under Settings → Apps, or installs it by itself with "Auto update" on. Every version upgrades your data from any older one, however many versions you skipped, and keeps a copy of your database from just before the upgrade.

## Backups and moving to a new box

PISTIL is part of your Home Assistant backups. It stops for the moment a backup takes and starts again by itself, so its database is never copied halfway through a change. Restoring a backup on a new box brings PISTIL back with every room, grow and photo.

## Taking it off

Uninstalling PISTIL deletes everything it kept, with every room, grow, photo and day of climate. Take a backup first if you might want them again.

## Your network

PISTIL opens no ports. Only Home Assistant can reach it, and Home Assistant tells it who's using it, so it has no logins of its own. It talks to Home Assistant and nothing else, and nothing it shows comes from the internet.

## Photos from outside the facility

If you reach Home Assistant through a proxy or tunnel of your own, check it lets uploads of 1 MB through (nginx's default). PISTIL keeps each photo upload under that. If a photo is still turned away, PISTIL says what answered (like 413) and notes it in its log.

## If something goes wrong

- In PISTIL, Settings shows the latest problems, and its Log page has the whole log, with a button to download it.
- The app's Log tab in Home Assistant (Settings → Apps → PISTIL → Log) shows the same, and anything that stopped PISTIL starting.
- When a page says something went wrong, it gives a reference. Send that and the log to whoever looks after your setup.
