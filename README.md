# PISTIL

**A cultivation room planner for Home Assistant, from Chill Division.**

**New.** 0.1.0 is the first version, and it's still being tried out.

PISTIL plans medicinal cannabis cultivation rooms. Give it your rooms and each cultivar's beats, and it lays out every grow's dates, from taking clones to the room reset, then keeps them in step as the grow goes. It runs as an app on your own Home Assistant, the box that already looks after your rooms, and needs no internet.

The name stands for Planning, Images, Schedules, Timelines, Insights and Logs.

<p>
<img src="docs/screenshots/desktop/today.png" alt="PISTIL's Today page on a desktop, with an overdue lollipop, what's coming up across four rooms, and a card for each room" width="600">
<img src="docs/screenshots/mobile/today.png" alt="The same Today page on a phone" width="220">
</p>

## What it does

- **Every checkpoint laid out.** Give each cultivar its beats (days to root clones, vege, flower and dry days, plants per m², days of Athena Fade, defoliation days) and PISTIL plans each grow's dates from them.
- **More than one cultivar in a room.** Split a room's canopy between cultivars, or leave one's m² empty to fill the rest, and PISTIL works out how many plants each needs and how many clones to take, with extra for any that don't make it. They flip together, and each is harvested on its own day. The room reset starts after the last harvest.
- **One grow after another.** Plan the next grow behind the one in the room. It goes in the day after the room reset, or on the reset's last day when both fit in one day, and its clones are dated to be rooted in time.
- **Dates that move together.** Ran a 10-day vege instead of 8? PISTIL shows everything that hangs off the flip, in this grow and the next one in the room, and asks whether it moves too.
- **What's due, wherever you are.** The Today page and your Home Assistant dashboard (in PISTIL's rose, if you like) show what's overdue and coming up, like "In 3 days · Take 108 Cultivar A clones for GR2". Tap Done as you walk the rooms.
- **Batch IDs.** Each cultivar in a grow gets an ID like 261214-CA, ending with the cultivar's abbreviation, from a format you set, and you can change any of them.
- **Photos of every grow.** Taken on your phone, grouped by grow day, and kept for looking back.
- **Each day's climate.** The average temperature, humidity, VPD and CO2 for every lights-on and lights-off period, from the room's sensors in Home Assistant.
- **A log for when things go wrong.** Errors show a reference, and the log downloads in one tap for whoever looks after your setup.
- **Light, quick and offline.** Made for a Raspberry Pi or a Home Assistant Green. Everything stays on your Home Assistant box, and nothing loads from the internet.

## How a grow is planned

Each checkpoint hangs off the one before it, so changing one date can carry the rest with it.

1. **Take clones**, the cultivar's rooting days before they go into the room.
2. **Transplant** into the room. That's vege day 0.
3. **Flip to flower** after the vege days. That's flower day 0.
4. **Extras** like defoliating on flower day 21, and **Athena Fade**, started the cultivar's fade days before harvest.
5. **Harvest** each cultivar after its own flower days. Its **dry** runs for its dry days, out of the room.
6. **Room reset** after the last harvest. The next grow goes in the day after it.

## See every page

[WALKTHROUGH.md](WALKTHROUGH.md) goes through every page of PISTIL on a desktop and a phone, with made-up rooms and cultivars.

## Installing

PISTIL installs like any other Home Assistant app, from this repository. [INSTALL.md](INSTALL.md) has what it needs, the steps, and setting it up for your rooms.

## Your data and backups

Everything PISTIL keeps is stored inside the app, so it survives updates and is included in your Home Assistant backups. Make sure automatic backups are turned on and copied somewhere off the box.

## For developers

[DEVELOPMENT.md](DEVELOPMENT.md) covers running PISTIL on your own PC with made-up grows, the tests, the screenshots, and the release checklist. [AGENTS.md](AGENTS.md) has the rules every change follows, and [docs/spec.md](docs/spec.md) is how PISTIL works.

## Licence

The Apache 2.0 licence, in [LICENSE](LICENSE).
