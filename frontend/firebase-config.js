export const firebaseConfig = {
  apiKey: "AIzaSyDdbXlDa09QC_LFuUAeV0z3EwBgWH6iu9w",
  authDomain: "dsa-final-project-d1b6f.firebaseapp.com",
  databaseURL:
    "https://dsa-final-project-d1b6f-default-rtdb.asia-southeast1.firebasedatabase.app",
  projectId: "dsa-final-project-d1b6f",
  storageBucket: "dsa-final-project-d1b6f.firebasestorage.app",
  messagingSenderId: "320950157763",
  appId: "1:320950157763:web:b3d3d40a76385e445bfd76",
  measurementId: "G-L805SWBQR8",
};

export function ensureFirebaseConfigured() {
  if (Object.values(firebaseConfig).some((value) => value.startsWith("YOUR_"))) {
    throw new Error(
      "Add your Firebase web app settings to frontend/firebase-config.js.",
    );
  }
}
