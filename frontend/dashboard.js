import {
  collection,
  doc,
  getDoc,
  getDocs,
  query,
  runTransaction,
  serverTimestamp,
  where,
} from "https://www.gstatic.com/firebasejs/13.4.0/firebase-firestore.js";
import { auth, db } from "./firebase.js";
import { onAuthStateChanged } from "https://www.gstatic.com/firebasejs/13.4.0/firebase-auth.js";
import { ensureFirebaseConfigured } from "./firebase-config.js";

const bookingForm = document.getElementById("booking-form");
const fieldSelect = document.getElementById("field");
const dateInput = document.getElementById("booking-date");
const timeInput = document.getElementById("booking-time");
const durationSelect = document.getElementById("duration");
const message = document.getElementById("booking-message");
const bookingsList = document.getElementById("bookings-list");
const bookingTimeZone = "Asia/Manila";
let activeUser;

const showMessage = (text, isError = false) => {
  message.textContent = text;
  message.className = isError
    ? "booking-message-error"
    : "booking-message-success";
  message.hidden = false;
};

const venueDateParts = (date = new Date()) => {
  const parts = new Intl.DateTimeFormat("en-US", {
    timeZone: bookingTimeZone,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).formatToParts(date);
  return Object.fromEntries(parts.map(({ type, value }) => [type, value]));
};

const formatDate = (date) =>
  new Intl.DateTimeFormat(undefined, {
    dateStyle: "medium",
    timeZone: bookingTimeZone,
  }).format(new Date(`${date}T00:00:00+08:00`));

const formatTime = (minuteOfDay) => {
  const date = new Date(
    Date.UTC(2020, 0, 1, Math.floor(minuteOfDay / 60), minuteOfDay % 60),
  );
  return new Intl.DateTimeFormat(undefined, {
    hour: "numeric",
    minute: "2-digit",
    timeZone: "UTC",
  }).format(date);
};

const slotReference = (field, date, minuteOfDay) =>
  doc(db, "bookingSlots", field, "dates", date, "slots", String(minuteOfDay));

const slotsForBooking = (booking) =>
  Array.from({ length: booking.duration * 2 }, (_, index) =>
    slotReference(
      booking.field,
      booking.date,
      booking.startMinute + index * 30,
    ),
  );

const renderBookings = (bookings, isLoading) => {
  bookingsList.replaceChildren();

  if (isLoading || bookings.length === 0) {
    const emptyState = document.createElement("p");
    emptyState.className = "booking-empty-state";
    emptyState.textContent = isLoading
      ? "Loading your bookings..."
      : "You don't have any bookings yet. Choose a field to get started.";
    bookingsList.append(emptyState);
    return;
  }

  const orderedBookings = [...bookings].sort((a, b) =>
    `${a.date}T${String(a.startMinute).padStart(4, "0")}`.localeCompare(
      `${b.date}T${String(b.startMinute).padStart(4, "0")}`,
    ),
  );

  orderedBookings.forEach((booking) => {
    const card = document.createElement("article");
    card.className = "booking-card";

    const details = document.createElement("div");
    details.className = "booking-card-details";

    const title = document.createElement("strong");
    title.textContent = booking.field === "field-a" ? "Field A" : "Field B";

    const schedule = document.createElement("span");
    schedule.className = "booking-card-schedule";
    schedule.textContent = `${formatDate(booking.date)} · ${formatTime(booking.startMinute)} · ${booking.duration} ${booking.duration === 1 ? "hour" : "hours"}`;

    const status = document.createElement("span");
    status.className = "booking-card-status";
    status.textContent = "Confirmed";

    const cancelButton = document.createElement("button");
    cancelButton.type = "button";
    cancelButton.textContent = "Cancel booking";
    cancelButton.addEventListener("click", async () => {
      cancelButton.disabled = true;
      try {
        const bookingReference = doc(db, "bookings", booking.id);
        const slotReferences = slotsForBooking(booking);
        await runTransaction(db, async (transaction) => {
          const bookingSnapshot = await transaction.get(bookingReference);
          if (
            !bookingSnapshot.exists()
            || bookingSnapshot.data().userId !== activeUser.uid
          ) {
            throw new Error(
              "That booking could not be found. Refresh your bookings and try again.",
            );
          }

          const slotSnapshots = await Promise.all(
            slotReferences.map((reference) => transaction.get(reference)),
          );
          slotSnapshots.forEach((slotSnapshot, index) => {
            if (
              slotSnapshot.exists()
              && slotSnapshot.data().bookingId !== booking.id
            ) {
              throw new Error(
                "The booking schedule changed. Refresh your bookings and try again.",
              );
            }
            if (slotSnapshot.exists()) {
              transaction.delete(slotReferences[index]);
            }
          });
          transaction.delete(bookingReference);
        });

        bookings = bookings.filter((item) => item.id !== booking.id);
        renderBookings(bookings, false);
        showMessage("Your booking was cancelled.");
      } catch (error) {
        console.error("Could not cancel the field booking.", error);
        showMessage(error.message || "The booking could not be cancelled.", true);
        cancelButton.disabled = false;
      }
    });

    details.append(title, schedule, status);
    card.append(details, cancelButton);
    bookingsList.append(card);
  });
};

const initializeDashboard = async () => {
  ensureFirebaseConfigured();

  const user = await new Promise((resolve, reject) => {
    let unsubscribe;
    let resolvedBeforeUnsubscribe = false;
    unsubscribe = onAuthStateChanged(
      auth,
      (currentUser) => {
        if (unsubscribe) {
          unsubscribe();
        } else {
          resolvedBeforeUnsubscribe = true;
        }
        resolve(currentUser);
      },
      reject,
    );
    if (resolvedBeforeUnsubscribe) unsubscribe();
  });
  if (!user) {
    window.location.replace("login.html");
    return;
  }
  activeUser = user;

  const userProfile = await getDoc(doc(db, "users", user.uid));
  if (!userProfile.exists()) {
    throw new Error("Your account profile is missing. Please register again.");
  }
  document.querySelector("[data-user-name]").textContent =
    userProfile.data().username;

  const today = venueDateParts();
  dateInput.min = `${today.year}-${today.month}-${today.day}`;

  document.querySelectorAll("[data-select-field]").forEach((link) => {
    link.addEventListener("click", () => {
      fieldSelect.value = link.dataset.selectField;
    });
  });

  let bookings = [];
  let bookingsReady = false;
  renderBookings(bookings, true);

  bookingForm.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (!bookingForm.reportValidity()) return;

    if (!bookingsReady) {
      showMessage(
        "Your bookings could not be verified. Refresh the page and try again.",
        true,
      );
      return;
    }

    const field = fieldSelect.value;
    const date = dateInput.value;
    const time = timeInput.value;
    const duration = Number(durationSelect.value);
    const [hour, minute] = time.split(":").map(Number);
    const startMinute = hour * 60 + minute;
    const startAt = new Date(`${date}T${time}:00+08:00`).getTime();

    if (minute !== 0 && minute !== 30) {
      showMessage("Choose a start time on the hour or half-hour.", true);
      return;
    }
    if (startAt <= Date.now()) {
      showMessage("Choose a future date and time for your booking.", true);
      return;
    }
    if (startMinute + duration * 60 > 24 * 60) {
      showMessage("Bookings must finish before midnight.", true);
      return;
    }

    const submitButton = bookingForm.querySelector('button[type="submit"]');
    submitButton.disabled = true;
    try {
      const bookingReference = doc(collection(db, "bookings"));
      const slotIds = Array.from({ length: duration * 2 }, (_, index) =>
        String(startMinute + index * 30),
      );
      const booking = {
        id: bookingReference.id,
        userId: user.uid,
        field,
        date,
        startMinute,
        duration,
        slotIds,
      };
      const slotReferences = slotsForBooking(booking);

      await runTransaction(db, async (transaction) => {
        const occupiedSlots = await Promise.all(
          slotReferences.map((reference) => transaction.get(reference)),
        );
        if (occupiedSlots.some((slot) => slot.exists())) {
          throw new Error(
            "That field is already booked for part of this time. Choose another time.",
          );
        }

        transaction.set(bookingReference, {
          userId: user.uid,
          field,
          date,
          startMinute,
          duration,
          slotIds,
          createdAt: serverTimestamp(),
        });
        slotReferences.forEach((reference) => {
          transaction.set(reference, {
            bookingId: bookingReference.id,
          });
        });
      });

      bookings = [...bookings, booking];
      renderBookings(bookings, false);
      showMessage("Your booking is confirmed.");
      bookingForm.reset();
      const currentVenueDate = venueDateParts();
      dateInput.min = `${currentVenueDate.year}-${currentVenueDate.month}-${currentVenueDate.day}`;
      document.getElementById("my-bookings").scrollIntoView({
        behavior: "smooth",
        block: "start",
      });
    } catch (error) {
      console.error("Could not create the field booking.", error);
      showMessage(error.message || "Your booking could not be saved.", true);
    } finally {
      submitButton.disabled = false;
    }
  });

  try {
    const userBookings = await getDocs(
      query(collection(db, "bookings"), where("userId", "==", user.uid)),
    );
    bookings = userBookings.docs.map((booking) => ({
      id: booking.id,
      ...booking.data(),
    }));
    bookingsReady = true;
    renderBookings(bookings, false);
  } catch (error) {
    renderBookings(bookings, false);
    console.error("Could not load account bookings.", error);
    showMessage(error.message || "Your bookings could not be loaded.", true);
  }
};

initializeDashboard().catch((error) => {
  console.error("Could not initialize the booking dashboard.", error);
  showMessage(error.message || "The booking dashboard could not be loaded.", true);
});
