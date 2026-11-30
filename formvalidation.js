// Instant feedback on the sign-up form. This is only for convenience:
// signup.php checks the same rules on the server, where they can't be skipped.
document.addEventListener("DOMContentLoaded", function () {
  var form = document.getElementById("signupForm");
  var errorBox = document.getElementById("formError");

  function fail(fieldId, message) {
    errorBox.textContent = message;   // textContent, not innerHTML: never inject HTML
    errorBox.hidden = false;
    document.getElementById(fieldId).focus();
    return false;
  }

  function validate() {
    var email = document.getElementById("email").value.trim();
    var username = document.getElementById("username").value.trim();
    var password = document.getElementById("password").value;
    var passwordConfirm = document.getElementById("passwordConfirm").value;

    if (email === "") return fail("email", "Email must be filled.");
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email))
      return fail("email", "Please enter a valid email address (e.g. name@example.com).");

    if (username === "") return fail("username", "Username must be filled.");
    if (!/^[A-Za-z0-9_]{3,32}$/.test(username))
      return fail("username", "Username must be 3-32 characters: letters, numbers or underscore.");

    if (password === "") return fail("password", "Password must be filled.");
    // at least 10 characters, with at least one letter and one digit; symbols allowed
    if (!/^(?=.*[A-Za-z])(?=.*\d).{10,}$/.test(password))
      return fail("password", "Password must be at least 10 characters with both letters and numbers.");

    if (passwordConfirm === "") return fail("passwordConfirm", "Please confirm your password.");
    if (password !== passwordConfirm) return fail("passwordConfirm", "Passwords do not match.");

    errorBox.hidden = true;
    return true;
  }

  form.addEventListener("submit", function (event) {
    if (!validate()) event.preventDefault();
  });
});
