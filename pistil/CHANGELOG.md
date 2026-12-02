## 0.2.3

- On a phone, each cultivar's clones sit under its plants on a grow's page, rather than running off the side of the card.

## 0.2.2

- On the plan form, "Pick a room first" sits beside the date, or under it on a phone, rather than half under the date box.

## 0.2.1

- **One grow in a room at a time.** When you plan a grow, PISTIL won't let it go into a room while another grow is still in it, or run into the next grow planned there. It tells you which cultivars are in the way, by their batch IDs, and the first day it can go in instead. Clones can still be taken while the grow before is in the room.
- **The date follows the room.** The date waits until you pick a room, then starts at the first day that room is free. Straight after follows whichever room you pick.
- The cultivar rows on the plan form line up however long a cultivar's name is, on a computer, a tablet or a phone.

## 0.2.0

- **Cultivar abbreviations.** Give a cultivar a short name, like CA, and its batch IDs end with it, like 261214-CA. It's optional, and a cultivar without one keeps its name in the ID. Batches that haven't started pick up a new abbreviation straight away.
- **Clones to take.** Each cultivar takes extra clones over the plants a grow needs, 20% unless you set it, for any that don't make it. The clone checkpoint says how many, like "Take 108 Cultivar A clones", on Today and on your dashboard.
- **Fill the room.** Leave a cultivar's m² empty when you plan a grow and it takes the rest of the room, shared evenly with any others left empty.
- **Batch ID options in view.** Settings lists everything a batch ID format can use, with what each gives today. The default format is now `{YY}{MM}{DD}-{abbr}`, and one you'd changed stays as it is.
- **What's new.** After an update, PISTIL shows what changed, once for everyone.
- **A rose dashboard card.** The card for your Home Assistant dashboard comes in PISTIL's rose too, for a dark or a light dashboard.
- **Photos that get through.** Photos are drawn 1920 pixels on the long side and each upload is kept under 1 MB, so a proxy in front of Home Assistant doesn't turn them away. If something still does, PISTIL says what answered and notes it in its log.
- Sensor readings on the room form show one decimal place, like 23.2 °C, and the lines between the sensors run the full width.

## 0.1.0

The first version of PISTIL, the planner for your cultivation rooms.

### What's new

- **Rooms.** Each room's canopy in square metres, how many days it takes to clean and reset, its light, and the sensors for its daily climate.
- **Cultivars.** The beats each cultivar needs to hit. Days to root clones, preferred vege, flower and dry days, plants per m², days of Athena Fade, and extras like defoliating on flower day 21.
- **Planning a grow.** Pick the room, when it goes in and the cultivars, and split the canopy between them. PISTIL works out the plants and lays out every checkpoint. A grow can follow the room's last one. It goes in the day after the room reset, or on the reset's last day if you tick that box.
- **Dates that move together.** Tick a checkpoint off late, or change its date, and PISTIL shows what hangs off it and asks whether that moves too, in this grow and the grows after it in the room.
- **Today.** What's overdue, due today and coming up across every room, with a Done button on each, and every room at a glance.
- **Photos.** Add photos from your phone as the grow goes. They're shrunk on the phone first, grouped by grow day, and kept for looking back on.
- **Daily climate.** Each lights-on and lights-off period's average temperature, humidity, VPD and CO2, from the room's sensors in Home Assistant.
- **Batch IDs.** Each cultivar in a grow gets an ID like 261214-CultivarA, from a format you set. Change any one as you go.
- **A log for when things go wrong.** Errors show a reference, and Settings shows the log with a download for support.
- **On your Home Assistant dashboard.** `sensor.pistil_upcoming` and a sensor for each room, plus a ready-made card to paste in.
- **Light or dark.** In Chill Division's look, with PISTIL's own rose.
