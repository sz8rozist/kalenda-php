// Kalenda foglalási widget: az iframe magasságát a tartalomhoz igazítja.
// Használat: <iframe data-kalenda src="https://.../embed/uzlet" ...></iframe> + <script src="https://.../embed.js" async></script>
(function () {
  window.addEventListener('message', function (event) {
    if (!event.data || event.data.type !== 'kalenda:height') return
    var frames = document.querySelectorAll('iframe[data-kalenda]')
    for (var i = 0; i < frames.length; i++) {
      if (frames[i].contentWindow === event.source) {
        frames[i].style.height = Math.ceil(event.data.height) + 'px'
      }
    }
  })
})()
