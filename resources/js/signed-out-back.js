// After signing out, the browser's Back button must not bring back a page that was drawn for the signed-in user
// (the back/forward cache keeps the old page in memory, name and all). A page with a logout form was drawn for a
// signed-in user: when it comes back from that cache, ask the server again. Still signed in, it simply reloads;
// signed out, the server shows the sign-in page instead.
window.addEventListener('pageshow', (event) => {
    if (! event.persisted) return;
    if (! document.querySelector('form[action$="/logout"]')) return;
    window.location.reload();
});
