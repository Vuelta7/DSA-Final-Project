const authForm = document.querySelector("[data-auth-form]");
const messageElement = document.querySelector("[data-auth-message]");
const logoutButton = document.querySelector("[data-logout]");
const dashboardName = document.querySelector("[data-user-name]");

let csrfToken = "";
let authReady = Promise.resolve(false);

const showMessage = (message, isError = false) => {
  if (!messageElement) return;
  messageElement.textContent = message;
  messageElement.classList.toggle("message-error", isError);
  messageElement.classList.toggle("message-success", !isError);
  messageElement.hidden = false;
};

const requestAuth = async (payload) => {
  const response = await fetch("/api/auth", {
    method: "POST",
    credentials: "same-origin",
    headers: {
      "Content-Type": "application/json",
      "X-CSRF-Token": csrfToken,
    },
    body: JSON.stringify(payload),
  });

  const result = await response.json();
  if (!response.ok) {
    if (response.status === 403) {
      csrfToken = "";
    }
    throw new Error(result.message || "The request could not be completed.");
  }
  return result;
};

const initializeAuth = async () => {
  try {
    const response = await fetch("/api/auth", {
      credentials: "same-origin",
      cache: "no-store",
    });
    const result = await response.json();
    if (!response.ok) {
      throw new Error(result.message || "Could not connect to the authentication service.");
    }

    csrfToken = result.csrfToken;

    if (dashboardName) {
      if (!result.authenticated) {
        window.location.replace("/login.html");
        return false;
      }
      dashboardName.textContent = result.user.name;
    } else if (authForm && result.authenticated) {
      window.location.replace("/dashboard.html");
      return false;
    }
    return true;
  } catch (error) {
    if (authForm) {
      showMessage(error.message || "Could not connect to the authentication service.", true);
    } else {
      console.error("Could not verify the current user session.", error);
    }
    return false;
  }
};

authForm?.addEventListener("submit", async (event) => {
  event.preventDefault();
  if (!authForm.reportValidity()) return;

  const submitButton = authForm.querySelector('button[type="submit"]');
  submitButton.disabled = true;
  try {
    if (!(await authReady) || !csrfToken) {
      throw new Error("Could not connect to the authentication service. Refresh and try again.");
    }

    const formData = new FormData(authForm);
    const payload = Object.fromEntries(formData.entries());
    payload.action = authForm.dataset.authForm;
    const result = await requestAuth(payload);

    if (payload.action === "login") {
      window.location.assign("/dashboard.html");
      return;
    }

    authForm.reset();
    showMessage(result.message);
  } catch (error) {
    showMessage(error.message || "The request could not be completed.", true);
  } finally {
    submitButton.disabled = false;
  }
});

logoutButton?.addEventListener("click", async () => {
  logoutButton.disabled = true;
  try {
    if (!(await authReady) || !csrfToken) {
      throw new Error("Could not verify your session. Refresh and try again.");
    }

    await requestAuth({ action: "logout" });
    window.location.replace("/login.html");
  } catch (error) {
    logoutButton.disabled = false;
    console.error("Could not log out.", error);
    window.alert(error.message || "Could not log out. Please try again.");
  }
});

authReady = initializeAuth();
