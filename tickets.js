// Switch between dates without reloading the page.
// (The date links also work without JavaScript: they reload tickets.php with ?date=...)
document.addEventListener('DOMContentLoaded', () => {
  const dateLinks = document.querySelectorAll('.date-options a');
  const timeGroups = document.querySelectorAll('.time-options');

  dateLinks.forEach(link => {
    link.addEventListener('click', e => {
      e.preventDefault();

      dateLinks.forEach(l => l.classList.remove('active'));
      link.classList.add('active');

      timeGroups.forEach(group => {
        group.hidden = group.dataset.date !== link.dataset.date;
      });
    });
  });
});
