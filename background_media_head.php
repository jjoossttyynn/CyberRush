<?php
// À inclure dans <head> de chaque page.
?>
<link rel="stylesheet" href="theme.css?v=void-pulsar-1">
<style>
  #background-video {
    position: fixed;
    right: 0;
    bottom: 0;
    min-width: 100%;
    min-height: 100%;
    width: auto;
    height: auto;
    z-index: -2;
    object-fit: cover;
    opacity: 0.4;
  }

  .overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    z-index: -1;
    background: radial-gradient(circle, rgba(36, 18, 70, 0.4) 0%, rgba(7, 6, 18, 0.95) 100%);
  }
</style>

