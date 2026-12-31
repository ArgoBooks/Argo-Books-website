// Shows an invoice or quote the business made in Argo Books inside the page, shrunk to fit when the screen is narrower than the document.
function portalShowDocumentFrame(iframe) {
  var container = iframe.parentNode;
  var fittedWidth = -1;

  function fit() {
    var doc = iframe.contentDocument;
    var available = container.clientWidth;
    if (!doc || !doc.documentElement || available === fittedWidth) return;
    fittedWidth = available;

    // The card keeps its height while the document is measured, so the page below it does not jump.
    container.style.minHeight = container.offsetHeight + "px";
    container.style.height = "";
    container.classList.remove("is-scaled");
    iframe.style.width = "";
    iframe.style.height = "";
    iframe.style.transform = "";

    // Reading the frame's width makes the browser resize it now, so the document inside is measured at that size.
    void iframe.offsetWidth;
    var natural = Math.max(doc.documentElement.scrollWidth, doc.body ? doc.body.scrollWidth : 0);
    var scale = natural > available + 1 ? available / natural : 1;

    if (scale < 1) {
      iframe.style.width = natural + "px";
      void iframe.offsetWidth;
    }
    iframe.style.height = doc.documentElement.scrollHeight + "px";

    if (scale < 1) {
      iframe.style.transform = "scale(" + scale + ")";
      container.style.height = Math.ceil(iframe.offsetHeight * scale) + "px";
      container.classList.add("is-scaled");
    }
    container.style.minHeight = "";
  }

  function show() {
    try {
      var doc = iframe.contentDocument;
      if (doc.getElementById("portal-frame-style")) return;

      // Strip the email wrapper's styling so the document fills the card.
      var style = doc.createElement("style");
      style.id = "portal-frame-style";
      style.textContent =
        "html, body { margin: 0 !important; padding: 0 !important; background: transparent !important; overflow: hidden !important; }" +
        "body > table { background: transparent !important; }" +
        "body > table > tbody > tr > td { padding: 0 !important; }" +
        "body > table > tbody > tr > td > table { max-width: 100% !important; width: 100% !important; box-shadow: none !important; border-radius: 0 !important; }";
      doc.head.appendChild(style);

      fit();
    } catch (e) {}
  }

  iframe.addEventListener("load", show);
  // On a slow connection the document can finish loading before this script runs, and then no load event is left to wait for.
  var loaded = iframe.contentDocument;
  if (loaded && loaded.readyState === "complete" && loaded.URL === "about:srcdoc") show();

  window.addEventListener("resize", function () {
    setTimeout(function () {
      try {
        fit();
      } catch (e) {}
    }, 100);
  });
}
