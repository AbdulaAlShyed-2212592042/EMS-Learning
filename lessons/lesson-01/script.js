const welcomeButton = document.querySelector("#welcome-button");
const welcomeMessage = document.querySelector("#welcome-message");

welcomeButton.addEventListener("click", () => {
  welcomeMessage.textContent = "Great start! You just used JavaScript to update this page.";
});
