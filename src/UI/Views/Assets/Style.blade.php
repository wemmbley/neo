<style>
    @font-face {
        font-family: 'Gilroy';
        src: local('Gilroy Heavy'), local('Gilroy-Heavy'),
        url('Resources/Fonts/Gilroy-Heavy.woff2') format('woff2'),
        url('Resources/Fonts/Gilroy-Heavy.woff') format('woff'),
        url('Resources/Fonts/Gilroy-Heavy.ttf') format('truetype');
        font-weight: 900;
        font-style: normal;
    }
    :root {
        --accent: rgb(244 38 255);
        --accent-muted: rgba(244, 38, 255, .2);
        --text: rgb(234 234 232);
        --text-half: rgba(234, 234, 232, .2);
        --text-muted: rgba(234, 234, 232, 0.9);
        --contrast: rgb(13 10 12);
        --font-accent: 'Gilroy', sans-serif;
        --font-default: ui-sans-serif, system-ui, sans-serif;
        --cut: 9px;

        /** Highlighter **/
        --tl-bg: #171717 !important;
        --tl-border: rgba(244, 38, 255, .2) !important;
    }
    body {
        background: var(--contrast);
        color: var(--text);
        font-family: var(--font-default);
    }
    h1,h2,h3,h4,h5,h6 {
        font-family: var(--font-accent);
        font-weight: bolder;
        font-size: 82px;
        line-height: .94;
        text-rendering: geometricPrecision;
        letter-spacing: -.015em;
    }
    p {
        line-height: 1.2;
        font-size: 22px;
        font-weight: bolder;
        color: var(--text-muted);
        text-rendering: geometricPrecision;
    }
    .accent {
        color: var(--accent);
        font-style: italic;
    }
    .container {
        padding: 2.5rem;
        max-width: 1240px;
        margin: auto;
    }
    .half-container {
        max-width: 590px;
        width: 100%;
    }
    .button {
        display: block;
        width: 184px;
        background: var(--accent);
        padding: 1rem 1.5rem;
        font-family: var(--font-accent);
        transition: 0.2s ease;
        clip-path: polygon(0 0, calc(100% - var(--cut)) 0, 100% var(--cut), 100% 100%, 0 100%);
        &:hover {
            background-color: var(--text);
            color: var(--contrast);
            transition: 0.2s ease;
        }
    }
    .button-secondary {
        display: block;
        width: 164px;
        padding: 1rem 1.5rem;
        font-family: var(--font-accent);
        transition: 0.2s ease;
        clip-path: polygon(0 0, calc(100% - var(--cut)) 0, 100% var(--cut), 100% 100%, 0 100%);
        &:hover {
            background-color: var(--text);
            color: var(--contrast);
            transition: 0.2s ease;
        }
    }
    .menu {
        border-bottom: 1px solid var(--text-half);
        display: flex;
        text-rendering: geometricPrecision;
        font-weight: bold;
        a {
            border-right: 1px solid var(--text-half);
            font-size: 22px;
            padding: 1rem 2rem;
            transition: ease 0.2s;
            &:hover {
                background-color: var(--text);
                color: var(--contrast);
                transition: ease 0.2s;
            }
            &:nth-last-child(1) {
                border-left: 1px solid var(--text-half);
            }
        }
    }
    .performance {
        border: 1px solid var(--text-half);
    }
    .progress {
        width: 220px;
        height: 20px;
        margin: 2px 15px;
    }
    .progress-accent {
        background-color: var(--accent);
    }
    .progress-muted {
        background-color: var(--text-half);
    }
    .tabs-content {
        max-width: 520px;
        max-height: 192px;
        overflow: hidden;
        padding: 1rem 1.5rem;
    }
    .tabs-content ul {
        list-style: none;
        /* Эти 3 линии для Opera */
        height: 320px;
        overflow: scroll;
        overflow-y: hidden;
    }
    .tabs-content ul li {
        width:960px;
        height:300px;
    }
</style>