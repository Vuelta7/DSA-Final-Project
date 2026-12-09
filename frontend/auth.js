import {
  createUserWithEmailAndPassword,
  deleteUser,
  onAuthStateChanged,
  signInWithEmailAndPassword,
  signOut,
} from "https://www.gstatic.com/firebasejs/13.4.0/firebase-auth.js";
import {
  doc,
  serverTimestamp,
  setDoc,
} from "https://www.gstatic.com/firebasejs/13.4.0/firebase-firestore.js";
import { auth, db, emailForUsername } from "./firebase.js";
import { ensureFirebaseConfigured } from "./firebase-config.js";

const authForm = document.querySelector("[data-auth-form]");
const messageElement = document.querySelector("[data-auth-message]");
const logoutButton = document.querySelector("[data-logout]");
const dashboardName = document.querySelector("[data-user-name]");
let authRequestPending = false;

const showMessage = (message, isError = false) => {
  if (!messageElement) return;
  messageElement.textContent = message;
  messageElement.classList.toggle("message-error", isError);
  messageElement.classList.toggle("message-success", !isError);
  messageElement.hidden = false;
};

const authErrorMessage = (error) => {
  switch (error.code) {
    case "auth/email-already-in-use":
      return "That username is already registered.";
    case "auth/invalid-credential":
    case "auth/user-not-found":
    case "auth/wrong-password":
      return "The username or password is incorrect.";
    case "auth/weak-password":
      return "Choose a password with at least 6 characters.";
    case "auth/operation-not-allowed":
      return "Enable Email/Password sign-in in Firebase Authentication.";
    default:
      return error.message || "Authentication could not be completed.";
  }
};

try {
  ensureFirebaseConfigured();
  onAuthStateChanged(auth, (user) => {
    if (authRequestPending) return;
    if (dashboardName && !user) {
      window.location.replace("login.html");
    } else if (authForm && user) {
      window.location.replace("dashboard.html");
    }
  });
} catch (error) {
  if (authForm) showMessage(error.message, true);
  else console.error("Could not initialize authentication.", error);
}

authForm?.addEventListener("submit", async (event) => {
  event.preventDefault();
  if (!authForm.reportValidity()) return;

  const submitButton = authForm.querySelector('button[type="submit"]');
  submitButton.disabled = true;
  authRequestPending = true;
  try {
    ensureFirebaseConfigured();
    const formData = new FormData(authForm);
    const username = String(formData.get("username") || "").trim();
    const password = String(formData.get("password") || "");
    const phone = String(formData.get("phone") || "").trim();
    const normalizedUsername = username.toLowerCase();

    if (!/^[a-zA-Z0-9_-]{3,20}$/.test(username)) {
      throw new Error("Username must be 3–20 letters, numbers, underscores, or hyphens.");
    }
    if (authForm.dataset.authForm === "register" && (phone.length < 6 || phone.length > 32)) {
      throw new Error("Enter a phone number between 6 and 32 characters.");
    }

    const email = emailForUsername(normalizedUsername);
    if (authForm.dataset.authForm === "register") {
      const credential = await createUserWithEmailAndPassword(auth, email, password);
      try {
        await setDoc(doc(db, "users", credential.user.uid), {
          username,
          phone,
          currencyPoints: 0,
          heatmap: { hints: 0 },
          rankpoints: 0,
          selectedColor: "2196f3",
          createdAt: serverTimestamp(),
        });
      } catch (error) {
        try {
          await deleteUser(credential.user);
        } catch (cleanupError) {
          console.error("Could not remove the incomplete authentication account.", cleanupError);
          try {
            await signOut(auth);
          } catch (signOutError) {
            console.error("Could not sign out after profile creation failed.", signOutError);
          }
        }
        throw error;
      }
    } else {
      await signInWithEmailAndPassword(auth, email, password);
    }

    window.location.assign("dashboard.html");
  } catch (error) {
    console.error("Authentication request failed.", error);
    showMessage(authErrorMessage(error), true);
  } finally {
    authRequestPending = false;
    submitButton.disabled = false;
  }
});

logoutButton?.addEventListener("click", async () => {
  logoutButton.disabled = true;
  try {
    await signOut(auth);
    window.location.replace("login.html");
  } catch (error) {
    console.error("Could not log out.", error);
    window.alert(error.message || "Could not log out. Please try again.");
    logoutButton.disabled = false;
  }
});
