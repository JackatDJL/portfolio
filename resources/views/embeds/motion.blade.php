.embed-demo .progress { transform-origin: left; }
@media (prefers-reduced-motion: no-preference) {
    .embed-demo .progress { animation: embed-progress 7s ease-in-out infinite; }
    .embed-demo .stage-next { animation: embed-next 7s linear infinite; }
    .embed-demo .stage-first { animation: embed-first 7s linear infinite; }
    .embed-demo .cursor { animation: embed-cursor 7s ease-in-out infinite; }
}
@keyframes embed-progress { 0%, 12%, 100% { transform: scaleX(.24); } 59%, 89% { transform: scaleX(1); } }
@keyframes embed-next { 0%, 48%, 100% { opacity: 0; } 54%, 92% { opacity: 1; } }
@keyframes embed-first { 0%, 48%, 100% { opacity: 1; } 54%, 92% { opacity: 0; } }
@keyframes embed-cursor { 0%, 13%, 100% { transform: translateX(0); } 57%, 89% { transform: translateX(132px); } }
