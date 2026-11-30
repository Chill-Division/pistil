# PISTIL

PISTIL plans your cultivation rooms. It lays out every grow's checkpoints from each cultivar's beats, moves them together when a date changes, keeps photos of each grow, and saves each room's daily climate from Home Assistant.

PISTIL stands for Planning, Images, Schedules, Timelines, Insights and Logs.

## Getting started

1. Open PISTIL from the sidebar.
2. Add your rooms. Give each its canopy in square metres and how many days it takes to clean and reset. Pick its light and its climate sensors from Home Assistant.
3. Add your cultivars, with the beats each needs to hit. Days to root clones, preferred vege days, flower days, dry days, plants per m², extra clones, days of Athena Fade, and extras like defoliating on flower day 21. Give each a short abbreviation, like CA, if you'd like batch IDs to use it.
4. Plan a grow. Pick the room and the cultivars, split the canopy between them, and press Show the dates to see every checkpoint before you plan it. The date starts at the first day the room is free. Leave a cultivar's m² empty and it takes the rest of the room.

From then on, the Today page shows what's due. Tap Done as you go.

## When dates change

Every checkpoint hangs off another one. The flip comes so many vege days after the transplant, a harvest so many flower days after the flip, and the next grow goes in the day after the room reset is done. When the reset and transplanting both fit in one day, tick the box on the plan form to transplant on the reset's last day instead.

A room holds one grow at a time, from its transplant to its room reset. PISTIL won't plan a grow into a room while another is still in it, and tells you which cultivars are in the way and the first day it can go in. The next grow's clones can still be taken while the one before is in the room, as they root somewhere else.

When you tick something off on another day, or change its date, PISTIL shows everything that hangs off it, in this grow and the grows planned after it in the room. You choose whether they move by the same number of days or keep their dates. Ticked-off checkpoints never move.

Days count from the start of each stage. The transplant day is vege day 0 and the flip day is flower day 0, so a 63-day cultivar is harvested on flower day 63, on the same weekday as the flip.

## Batch IDs

Each cultivar in a grow is a batch, with an ID like 261214-CA, made of the date its clones are taken and the cultivar's abbreviation (or its name, when it has none). Set your own format on the Settings page, which lists everything it can use with what each gives today. That's the date, the cultivar (its abbreviation, in full, in capitals or as initials), the room and the grow's number. You can type a different ID for any batch on the plan form or on its grow's page.

Until a batch starts, its ID follows its date, the format and the cultivar's abbreviation, so planned grows keep matching IDs when dates move. Once its clones are taken, or you type an ID, it stays as it is.

## Clones

Each cultivar takes extra clones over the plants a grow needs, for any that don't make it. That's 20% unless you set it on the cultivar (Settings sets what new cultivars start with). A grow keeps the clones it was planned with, and its clone checkpoint says how many to take, like "Take 108 Cultivar A clones" for 90 plants.

## Photos

Tap Add photo on a room or grow. On a phone it offers the camera or your photo library. Photos are shrunk on the phone to 1920 pixels on the long side, and the upload kept under 1 MB, before they're sent. Their location data is dropped. 1 MB is the limit many proxies in front of Home Assistant set, nginx's included. If a photo is still turned away, PISTIL says what answered and its log notes it. They're grouped by grow day on the grow's Photos page.

## Daily climate

For each room with sensors, PISTIL saves the average, lowest and highest temperature, humidity, VPD and CO2 for every lights-on and lights-off period. It reads when the lights were really on from the room's light in Home Assistant, or uses the times you set for the room. With no VPD sensor, it works VPD out from the temperature and humidity.

Home Assistant keeps 10 days of history unless you've changed its recorder settings, so a gap longer than that while PISTIL is stopped leaves those days empty.

## On your dashboard

PISTIL keeps these entities up to date in Home Assistant:

- `sensor.pistil_upcoming`, with the checkpoints due in the next 30 days in its attributes
- a `sensor.pistil_` entity for each room, saying where its grow is up to

Settings in PISTIL has a ready-made Markdown card to paste into a dashboard, in Home Assistant's own look or in PISTIL's rose (one for a dark dashboard, one for a light one). Home Assistant forgets these entities when it restarts, and PISTIL sends them again within five minutes.

## If something goes wrong

PISTIL logs what goes wrong, both in its own log and in the app's Log tab in Home Assistant. If a page says something went wrong, it gives a reference. Settings in PISTIL shows the latest problems, the whole log, and a button to download it, so you can send it to whoever looks after your setup.

## Updates

Update PISTIL whenever suits. Each version upgrades your data from any older one, however many versions you skipped, and keeps a copy of your database from just before the upgrade. The first person to open PISTIL after an update sees what changed, once for everyone. Settings → What's new has the whole list.

## Backups

Everything PISTIL keeps is inside the app, so it's part of your Home Assistant backups. PISTIL stops for the moment a backup takes, so its database is never copied halfway through a change. Make sure your backups are copied somewhere off the box.

## Who can use it

Like other apps, PISTIL shows in the sidebar for Home Assistant administrators. What each person ticks off is recorded under their Home Assistant name.
