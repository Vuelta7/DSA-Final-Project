# Football appointment

The app uses Firebase Authentication for username/password sign-in and Cloud
Firestore for user profiles and bookings. Passwords are handled by Firebase
Authentication and are never saved in Firestore. Since the app uses usernames
instead of email addresses, each username maps to an internal Firebase Auth
email identifier; users do not need to provide an email address.

## Run locally

1. Make sure `frontend/firebase-config.js` contains this project's Firebase web
   app configuration.
2. In Firebase Console, enable **Email/Password** under Authentication >
   Sign-in method and create a Cloud Firestore database.
3. Deploy the Firestore rules:
   `firebase deploy --only firestore:rules --project dsa-final-project-d1b6f`
   (or paste `firestore.rules` into the Firebase Console Rules editor and
   publish).
4. Open `frontend/login.html` with VS Code Live Server.

No Firebase Hosting deployment, Cloud Functions, or Blaze plan is required for
local use. The local browser origin may need to be added under Authentication >
Settings > Authorized domains.

## Firestore data

Each account gets a private `users/{uid}` profile with `username`, `phone`,
`currencyPoints`, `heatmap.hints`, `rankpoints`, `selectedColor`, and
`createdAt`. Firestore rules allow users to read their own profile and bookings
only. Booking documents and their half-hour slot locks are written atomically;
rules validate the authenticated owner and matching slot locks.
Users may delete their own profile document.

The `password` field shown in the reference image should not be created.
Passwords belong to Firebase Authentication, not Firestore documents. Do not
put real passwords or other sensitive credentials in Firestore.
Because accounts use generated email identifiers rather than a real email
address, password reset and account recovery are not available in this demo.

Bookings use the venue timezone (`Asia/Manila`). The client checks that a
booking starts in the future; Firestore rules validate the booking shape and
slot locks but cannot provide trusted server-side time validation.

## Existing demo data

The previous demo allowed public unauthenticated bookings. The updated rules
require sign-in and do not expose user profiles. Old demo bookings are not
converted to authenticated accounts and may no longer be visible or
cancellable.
