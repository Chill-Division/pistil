# PISTIL design notes

PISTIL (Planning, Images, Schedules, Timelines, Insights and Logs) is a Home Assistant app for planning medicinal cannabis cultivation rooms. It lives in the `pistil` repository, and its app slug is `pistil`, which can never change once people install it.

This file sets out how PISTIL works, the decisions made so far, and the assumptions still to check. The code follows it. When the two disagree, fix one of them in the same change.

## Decisions so far

Agreed on 30 November 2026.

- **Name.** PISTIL on screen, and `pistil` for the repository and the slug (renamed from `growdiary` on 30 November, before anything was installed).
- **Colour.** Rose. Buttons #BE185D, hover and small text #9D174D, on dark #F472B6. Overdue marks stay red (#B42318) and always carry a word as well, so colour is never the only signal.
- **Two cultivars in one room.** The room has one vege length and one flip date. Each cultivar is harvested on its own day, with its own Athena Fade, defoliation and dry. The room reset starts after the last harvest.
- **Lights for the climate averages.** Each room can name its light (a `light`, `switch`, `input_boolean` or `binary_sensor` entity) and PISTIL reads when it was really on. A room without one uses a typed lights-on time and hours for vege and flower.
- **Built like our other apps.** PHP, SQLite, nginx and Pico CSS with Inter, as in Visitors, GRACe and BUD. No build step, nothing loaded from the internet, and light and dark themes.
- **Batch IDs** (30 November). Each grow gets an ID like YYMMDD-Cultivar by default, from a format set in Settings, and each one can be changed on the fly.
- **The next grow goes in the day after a room reset** (30 November). A reset can take most of a day and transplanting a few hours more, so following a grow, the new one goes in the day after the reset finishes. A tick box on the plan form puts it on the reset's last day instead. The transplant day is vege day 0, the way the flip day is flower day 0.
- **PISTIL stands alone.** GRACe never talks to PISTIL, and GRACe has no batch IDs (it keeps data entry to a minimum).
- **Logging, and upgrades across skipped versions** (30 November). Errors are logged where a person can find them. Every release must upgrade any older database in place (0.1 straight to 0.4), as well as install fresh, on a Raspberry Pi as well as a PC.
- **0.2.0** (30 November):
  - A cultivar can have a short abbreviation, and batch IDs end with it by default, or with the name when there's none.
  - Each cultivar takes extra clones over the plants needed, 20% unless set (90 plants means taking 108 clones). The clone checkpoint says how many.
  - A cultivar left without m² on the plan form fills the rest of the room.
  - Settings shows the batch ID options in a box that stays in view.
  - What's new pops up after an update, as in GRACe Portal and PHASE Control.
  - The dashboard card comes in PISTIL's rose too.
- **0.2.1** (1 December):
  - A room holds one grow at a time, from its transplant to its room reset done. Clones don't count. They root outside the room, so the next grow's clones can be taken while the one before is still in it.
  - The plan form's date waits for a room, then starts at the day after the room's last reset (or today, once that's past). Straight after follows whichever room is picked.

## The pieces

- **Room.** A cultivation room such as GR2. It has a canopy area in m², how many days it takes to clean and reset, its light, and the sensors whose readings make its daily climate.
- **Cultivar.** The library entry for a strain, with the beats it needs to hit. Days to root clones, preferred vege days, flower days, dry days, plants per m², extra clones (a percentage), days of Athena Fade, and extra checkpoints such as "Defoliate on flower day 21". It can have a short abbreviation, like CA, for batch IDs.
- **Grow.** One run of a room, from clones to a clean room. It has one or more cultivars, each with its share of the canopy. A cultivar's plants are its m² times its plants per m², rounded down, and its clones are that plus its extra, rounded up. The shares can't add up to more than the room's canopy. A cultivar planned with no m² takes what the others leave, shared evenly (in tenths of a m², never more than there is) when several are left empty.
- **Checkpoint.** A dated beat in a grow, such as Take clones, Transplant, Flip, Defoliate, Start Athena Fade, Harvest, Dry finished and Room reset done. Each is ticked off when it's done, with the date and who did it.
- **Photo.** A picture taken during a grow, dated and filed against the grow (and a cultivar, if one is picked), so you can look back at earlier grows.
- **Climate period.** The time-weighted average temperature, humidity, VPD and CO2 in one room for one lights-on or lights-off period. A climate day is a lights-on period and the lights-off period after it.

A grow takes a copy of each cultivar's numbers when it's planned. Changing a cultivar later changes the grows planned after that, never the ones already planned or running.

## Batch IDs

Each cultivar in a grow is a batch, because two cultivars sharing a room are two batches. Each gets an ID made from the format on the Settings page, `{YY}{MM}{DD}-{abbr}` to start with, so Cultivar A (abbreviated CA) whose clones are taken on 14 December 2026 is 261214-CA. A cultivar with no abbreviation gives its name instead, 261214-CultivarA. Installs from 0.1.x had `{YY}{MM}{DD}-{cultivar}`, and the 0.2.0 upgrade moves that to the new default unless it was changed.

- The date is the day its clones are taken, or (a Settings choice) the day it goes into the room.
- The format can also use the full year, the cultivar's name in full, in capitals or as initials, the room and the grow's number in the room. Settings lists them all, with what each gives today.
- Until the batch starts (its clones are taken), its ID follows its date, the format and its cultivar's abbreviation. A planned grow whose dates move keeps a matching ID, and a new format in Settings or a new abbreviation reaches planned batches too.
- Once the batch has started, or someone types its ID on the plan form or the grow's page, it never changes by itself. A typed ID can be handed back to the format.
- IDs are unique, whatever their capitals. A made-up one that's taken gets -2, -3 and so on. A typed one that's taken is refused, saying which batch has it.

## How a grow's dates are worked out

Every checkpoint hangs off another one, a set number of days before or after it.

| Checkpoint | Hangs off | Days |
| --- | --- | --- |
| Transplant (the grow starts in the room) | The room's previous Room reset done, or a date you pick | 1, or 0 when ticked to go in on the reset's last day |
| Take clones, one per cultivar | Transplant | minus the cultivar's rooting days |
| Flip to flower | Transplant | the grow's vege days |
| Defoliate and other extras | Take clones, Transplant, Flip or Harvest | as set on the cultivar |
| Start Athena Fade, one per cultivar | That cultivar's Harvest | minus its fade days |
| Harvest, one per cultivar | Flip | the cultivar's flower days |
| Dry finished, one per cultivar | That cultivar's Harvest | its dry days |
| Room reset done | The last Harvest | the room's reset days |

So a grow planned behind another in the same room starts the day after that room's reset is done (or on its last day, if ticked), and its clones are taken that many rooting days earlier. With 14 rooting days and a 2-day reset, a harvest in 15 days means taking clones in 4 days, or in 3 days if the grow goes in on the reset's last day.

### One grow in a room at a time

A grow has its room from its transplant to its room reset done, and no other grow can have it then. Planning on a date that would share the room is refused (`Planner::clash`), whether the new grow would go in while another is still there or still be there when the next one goes in. The message names the cultivars in the way with their batch IDs, which say more than a grow's code, and the first day the new one can go in (`Planner::firstFit`, the date picked or the day after one of the room's resets), with what it would follow when that's a later grow. Touching is fine. A grow can go in on the day the reset before it finishes, as the same-day box allows, and its own reset can finish on the day the next one goes in. Cancelled grows don't count, and nor do clones, which are taken and rooted outside the room. js/pistil.js warns of the same thing in the same words as the date is picked.

### When a date changes

Change a checkpoint's date, or tick it off on a different day than planned, and PISTIL works out every checkpoint that hangs off it, in this grow and in the grows planned after it in the same room. It shows that list with the old and new dates and offers two choices.

- **Move them too.** Everything that follows moves by the same number of days. A 10-day vege instead of 8 moves the flip, the harvests, fades, defoliations and dry, the reset, and the next grow's transplant and clones.
- **Just this one.** Only this checkpoint moves. The rest keep their dates.

Ticked-off checkpoints never move, because they're what happened. A checkpoint that hangs off a ticked-off one works from the day it was really done.

### Counting days

The day a stage starts is day 0. "Flower day 21" is three weeks after the flip, and a 63-day cultivar is harvested on flower day 63, on the same weekday as the flip. Vege days count from the transplant the same way, so the transplant day is vege day 0, and a room's reset days count from the last harvest.

## Today, and the Home Assistant dashboard

The Today page lists what's overdue, what's due today and what's coming up, across every room, with a Done button on each. A room card shows its stage ("Flower day 48 of 63"), the canopy split between cultivars with plant counts, the next checkpoint and yesterday's climate.

PISTIL keeps these Home Assistant entities up to date.

- `sensor.pistil_upcoming`. How many checkpoints are overdue or due in the next 7 days, with the next 30 days of checkpoints in its attributes.
- `sensor.pistil_<room>` for each room. Its stage (such as "Flower day 48"), with the grow, cultivars, plant counts, harvest dates, next checkpoint and yesterday's climate in its attributes.

The Settings page gives you a ready-made Markdown card to paste into a dashboard. It lists what's coming up ("In 3 days · Take 108 Cultivar A clones for GR2") and needs no extra installs. It comes in Home Assistant's own look, or in PISTIL's rose using `<font color>` and `<ha-icon>` (which the Markdown card allows), with one rose card for a dark dashboard and one for a light one, as a card can't tell which theme it's in. Home Assistant forgets these entities when it restarts, so PISTIL sends them again within a few minutes.

## Photos

Take a photo from a grow or room page (on a phone it opens the camera). The phone shrinks it to 1920 pixels on the long side before sending it, and keeps the upload (photo and thumbnail together) under 1 MB, as GRACe Portal does. The quality steps down from 0.9 in 0.05s, then the pixels, never under 800. Many proxies in front of Home Assistant turn away anything over 1 MB (nginx's own limit), and small photos are quick over the facility Wi-Fi and keep backups small. When something on the way turns a photo away anyway, the phone says what answered and PISTIL's log gets a note. The photo's location data is dropped on the way. The date comes from the photo itself where it can.

Photos are grouped by day ("Flower day 23") on the grow's page, and every past grow keeps its photos.

## Daily climate

Once each lights-on or lights-off period has finished, PISTIL asks Home Assistant for the room's sensor history over that period and saves the time-weighted average, lowest and highest temperature, humidity, VPD and CO2. More than one sensor of a kind are averaged together. Without a VPD sensor, VPD is worked out from the temperature and humidity at each moment (air VPD). Readings in °F are converted to °C.

Home Assistant keeps 10 days of history by default, so if PISTIL is stopped for longer than that, the days in between have no climate.

## Logs

PISTIL keeps its own log in `/data/logs`, rotated so it stays near 2 MB, and writes every entry to the app's Log tab in Home Assistant too. Unexpected errors carry a short reference, which the error page shows, so a grower can say exactly which one they hit. The Settings page shows the latest warnings and errors, with the whole log and a download to send to support. A problem that repeats, like Home Assistant being down, is logged once and again when it's fixed, not every minute.

## Upgrades

People update when they get round to it, so a version has to upgrade any older database in place, however many versions it skips, as well as install fresh.

- The database is upgraded in numbered steps, all of them in one go, and all or nothing. A copy of the database as it was is kept first (the newest three in `/data/backups`). If any step fails, or leaves anything pointing at a row that's gone, nothing changes and the log says why.
- Each release saves a database full of made-up data. Every later version's tests upgrade every one of them and check the result matches a new database, keeps every row, keeps the schedule rule and opens every page.
- The app image takes PHP 8.4, or 8.3 or 8.5, whichever the Home Assistant base image's Alpine has, so it keeps building as Home Assistant moves on. CI builds it on an older and the latest base, for x86 and ARM, and starts it new and upgraded, every week as well as for every change.

## Storage and backups

Everything lives in the app's `/data` folder, which updates and restarts don't touch and Home Assistant backs up. The database is `/data/pistil.db` and photos go under `/data/photos`. Neither path may ever change. The log is in `/data/logs` and copies from before upgrades in `/data/backups`. The app is stopped for the few seconds or minutes a backup takes (Home Assistant's cold backup), so the database is never copied halfway through a change.

## Pages

- Today
- Rooms, and a page for each room with its grows, planned grows and recent climate
- A page for each grow with its timeline, cultivars, photos, climate and history
- Plan a grow
- Cultivars
- Settings, with defaults, Home Assistant, the dashboard card and storage

## How it's built

- nginx, PHP-FPM (started only when a page is asked for) and one background loop that wakes once a minute to send the Home Assistant entities and work out finished climate periods. Idle, it needs a few MB of memory, so it suits a Raspberry Pi or a Home Assistant Green.
- The PHP code sits outside the web folder, and only `index.php` runs.
- Only Home Assistant's ingress can reach it, so there's no login of its own. Who did what comes from the Home Assistant user.
- Pages are made on the server, with a little plain JavaScript for the date dialog, the canopy split and photos.
- Everything the app needs ships with it, so it works on a box with no internet.

## Tests

Plain PHP tests in `tests/php`, run by `php tests/run.php`, and browser tests for the JavaScript in `tests/js`. GitHub Actions runs them on every pull request, the PHP ones inside the app's own image. They cover the date maths and moving dates most of all, plus the climate averages, photos, Home Assistant calls (against a stand-in), pages, and checks on wording, versions and the PHP functions the image has.

## Also decided

These came up while building PISTIL, and were agreed on 30 November.

- Vege happens in the room. Clones go straight in once the room is reset.
- Drying happens in another room, so it doesn't hold up this one.
- Rooting days belong to the cultivar, 14 by default.
- Plant counts round down.
- Each cultivar in a grow is its own batch, dated by the day its clones are taken unless Settings says the day it goes into the room.
- The fade checkpoint is called Start Athena Fade. A facility on another nutrient line can rename it in Settings.
- A grow that was already under way when it went into PISTIL can be caught up, ticking off everything before today on its planned day.
- What's new shows once for the whole install, not once per phone. A new install never sees it, and one from before 0.2.0 sees only the newest notes.
- Extra clones round up, so there's never a clone short.

## Later

- Compare a photo with earlier grows of the same cultivar on the same day.
- Exports, as CSV and a full JSON copy.
- Reminders on a phone through Home Assistant's notify services.
- A calendar feed.
