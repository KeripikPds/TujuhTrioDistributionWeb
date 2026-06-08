const form = document.getElementById("loginForm");
const emailInput = document.getElementById("email");
const passwordInput = document.getElementById("password");
const togglePassword = document.getElementById("togglePassword");
const clientMessage = document.getElementById("clientMessage");

function showClientError(message) {
  clientMessage.textContent = message;
  clientMessage.classList.remove("d-none");
}

function clearClientError() {
  clientMessage.textContent = "";
  clientMessage.classList.add("d-none");
}

togglePassword.addEventListener("click", () => {
  const isHidden = passwordInput.type === "password";
  passwordInput.type = isHidden ? "text" : "password";
  togglePassword.textContent = isHidden ? "Sembunyi" : "Lihat";
});

form.addEventListener("submit", (event) => {
  clearClientError();

  const email = emailInput.value.trim();
  const password = passwordInput.value.trim();

  emailInput.classList.remove("input-error");
  passwordInput.classList.remove("input-error");

  if (email === "" && password === "") {
    event.preventDefault();
    emailInput.classList.add("input-error");
    passwordInput.classList.add("input-error");
    showClientError("Email dan password wajib diisi.");
    return;
  }

  if (email === "") {
    event.preventDefault();
    emailInput.classList.add("input-error");
    showClientError("Email wajib diisi.");
    return;
  }

  if (!email.includes("@") || !email.includes(".")) {
    event.preventDefault();
    emailInput.classList.add("input-error");
    showClientError("Format email tidak valid.");
    return;
  }

  if (password === "") {
    event.preventDefault();
    passwordInput.classList.add("input-error");
    showClientError("Password wajib diisi.");
  }
});
