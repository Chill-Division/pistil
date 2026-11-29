# PISTIL

PISTIL plans your cultivation rooms. It lays out every grow's checkpoints from each cultivar's beats, moves them together when a date changes, keeps photos of each grow, and saves each room's daily climate from Home Assistant.

PISTIL stands for Planning, Images, Schedules, Timelines, Insights and Logs.

## Getting started

1. Open PISTIL from the sidebar.
2. Add your rooms. Give each its canopy in square metres and how many days it takes to clean and reset. Pick its light and its climate sensors from Home Assistant.
3. Add your cultivars, with the beats each needs to hit. Days to root clones, preferred vege days, flower days, dry days, plants per m², days of Athena Fade, and extras like defoliating on flower day 21.
4. Plan a grow. Pick the room and the cultivars, split the canopy between them, and press Show the dates to see every checkpoint before you plan it.

From then on, the Today page shows what's due. Tap Done as you go.

## When dates change

Every checkpoint hangs off another one. The flip comes so many vege days after the transplant, a harvest so many flower days after the flip, and the next grow goes in the day after the room reset is done. When the reset and transplanting both fit in one day, tick the box on the plan form to transplant on the reset's last day instead.

When you tick something off on another day, or change its date, PISTIL shows everything that hangs off it, in this grow and the grows planned after it in the room. You choose whether they move by the same number of days or keep their dates. Ticked-off checkpoints never move.

Days count from the start of each stage. The transplant day is vege day 0 and the flip day is flower day 0, so a 63-day cultivar is harvested on flower day 63, on the same weekday as the flip.

## Batch IDs

Each cultivar in a grow is a batch, with an ID like 261214-CultivarA, made of the date its clones are taken and the cultivar. Set your own format on the Settings page, using the date, the cultivar (in full, in capitals or as initials), the room and the grow's number. You can type a different ID for any batch on the plan form or on its grow's page.

Until a batch starts, its ID follows its date, so planned grows keep matching IDs when dates move. Once its clones are taken, or you type an ID, it stays as it is.

## Photos

Tap Add photo on a room or grow. On a phone it offers the camera or your photo library. Photos are shrunk on the phone to 2560 pixels on the long side before they're sent, and their location data is dropped. They're grouped by grow day on the grow's Photos page.

## Daily climate

For each room with sensors, PISTIL saves the average, lowest and highest temperature, humidity, VPD and CO2 for every lights-on and lights-off period. It reads when the lights were really on from the room's light in Home Assistant, or uses the times you set for the room. With no VPD sensor, it works VPD out from the temperature and humidity.

Home Assistant keeps 10 days of history unless you've changed its recorder settings, so a gap longer than that while PISTIL is stopped leaves those days empty.

## On your dashboard

PISTIL keeps these entities up to date in Home Assistant:

- `sensor.pistil_upcoming`, with the checkpoints due in the next 30 days in its attributes
- a `sensor.pistil_` entity for each room, saying where its grow is up to

Settings in PISTIL has a ready-made Markdown card to paste into a dashboard. Home Assistant forgets these entities when it restarts, and PISTIL sends them again within five minutes.

## If something goes wrong

PISTIL logs what goes wrong, both in its own log and in the app's Log tab in Home Assistant. If a page says something went wrong, it gives a reference. Settings in PISTIL shows the latest problems, the whole log, and a button to download it, so you can send it to whoever looks after your setup.

## Updates

Update PISTIL whenever suits. Each version upgrades your data from any older one, however many versions you skipped, and keeps a copy of your database from just before the upgrade.

## Backups

Everything PISTIL keeps is inside the app, so it's part of your Home Assistant backups. PISTIL stops for the moment a backup takes, so its database is never copied halfway through a change. Make sure your backups are copied somewhere off the box.

## Who can use it

Like other apps, PISTIL shows in the sidebar for Home Assistant administrators. What each person ticks off is recorded under their Home Assistant name.
