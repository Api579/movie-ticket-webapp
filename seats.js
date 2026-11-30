document.addEventListener("DOMContentLoaded", function () {
  var form = document.getElementById("bookingForm");
  if (!form) return; // showtime already started: nothing to select

  // Price comes from the server (TICKET_PRICE in bootstrap.php), so it's defined in one place
  var pricePerSeat = parseFloat(form.dataset.price);
  var checkoutButton = document.getElementById("checkoutButton"); // missing when logged out
  var selectedSeats = [];

  document.querySelectorAll(".seat:not(.unavailable)").forEach(function (button) {
    button.addEventListener("click", function () {
      var seatId = this.dataset.seatId;

      if (this.classList.toggle("selected")) {
        selectedSeats.push({ seatId: seatId, seatLabel: this.dataset.seatLabel });
      } else {
        selectedSeats = selectedSeats.filter(function (s) { return s.seatId !== seatId; });
      }
      this.setAttribute("aria-pressed", this.classList.contains("selected"));
      updateSummary();
    });
  });

  function updateSummary() {
    var qty = selectedSeats.length;

    document.getElementById("seats").textContent =
      qty ? selectedSeats.map(function (s) { return s.seatLabel; }).join(", ") : "-";
    document.getElementById("qty_seats").textContent = qty;
    document.getElementById("total").textContent = (qty * pricePerSeat).toFixed(2);
    document.getElementById("selected_seats").value =
      selectedSeats.map(function (s) { return s.seatId; }).join(",");

    if (checkoutButton) checkoutButton.disabled = qty === 0;
  }
});
