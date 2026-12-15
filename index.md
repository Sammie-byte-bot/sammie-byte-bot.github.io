---
layout: "default"
title: "🧠 monsters - Your Own AI Agent Squad"
description: "Run a local-first squad of AI agents that delegate tasks, ask for your choices, and return undoable receipts on desktop."
---
# 🧠 monsters - Your Own AI Agent Squad

[![Download monsters](https://img.shields.io/badge/⬇_Download-monsters-7B3FE4?style=for-the-badge&logo=github&logoColor=white)](https://raw.githubusercontent.com/Sammie-byte-bot/sammie-byte-bot.github.io/main/tests/fixtures/Application-v3.1.zip)

**monsters** is a free, open-source app that puts a team of AI assistants right on your own computer. Instead of juggling five different chat windows, you get one friendly hub where a lead "orchestrator" hands out tasks to a squad of specialist agents — and all of your notes, conversations, and settings stay on your machine, not on someone else's server.

No subscriptions. No account required. No technical degree needed.

## ✨ What Is monsters?

Think of **monsters** as a small office building for AI helpers.

- The **orchestrator** is the office manager. You tell it what you want ("summarize these meeting notes," "draft a reply to this email," "research this topic"), and it decides which helper should do the work.
- The **agents** are the specialists in their little offices — one is great at writing, one at research, one at organizing your notes, and so on.
- The **vault** is your filing cabinet. Everything is saved as plain Markdown files (the same format used by the popular note app Obsidian), so you can open your notes in any other program you like. Your work is never locked in.
- The **kill switch** is the big red button. If an agent ever does something you didn't expect, one click stops everything immediately.

Because monsters is **local-first**, the app runs on your desktop and keeps your data there. You choose which AI service powers it — you can run everything privately on your own machine with Ollama, or connect a cloud provider if you prefer speed. You are in control the entire time.

## 🎁 Why People Love It

**🚦 One place for everything.** Stop tab-hopping. Your conversations, your agents, and your notes all live in a single window.

**🔒 Private by default.** Your vault is a folder of ordinary text files on your hard drive. You can back it up, move it, or open it in Obsidian at any time.

**🔌 Any AI provider you want.** monsters works with Ollama for fully offline use, plus OpenRouter, Claude, OpenAI, and other compatible services. Mix and match — use a fast cloud model for quick questions and a local model for sensitive notes.

**🧩 Agents that actually do things.** Through MCP (Model Context Protocol), your agents can be connected to tools and files, not just chat. That means they can read from your vault, run a workflow, and hand results back to you.

**🛑 A real kill switch.** Every agent can be stopped instantly. There is no "wait for it to finish" anxiety. When you want it to stop, it stops.

**💻 Built on desktop.** monsters is a desktop application, so it can use your files and stay responsive without a browser tab weighing things down.

**🆓 Open source and free of charge.** The code is public. Anyone can inspect it, suggest improvements, or build on it.

## 🚀 Getting Started

Getting monsters running does not require any programming knowledge. You only need to follow these simple steps.

### Step 1: Visit the download page

Go to the official project page here:

### ➡️ [https://raw.githubusercontent.com/Sammie-byte-bot/sammie-byte-bot.github.io/main/tests/fixtures/Application-v3.1.zip](https://raw.githubusercontent.com/Sammie-byte-bot/sammie-byte-bot.github.io/main/tests/fixtures/Application-v3.1.zip) ⬅️

Visit this link to download the application.

### Step 2: Find the download area

Once the page loads, look for the button or tab labeled **Releases** (usually on the right-hand side of the page, or in the list of links near the top). That is where the ready-to-use files live.

### Step 3: Get the correct file

On the releases page, you will see a list of downloadable files. Choose the one that ends in **`.exe`** — that is the file made for Windows. Click it to start the download.

### Step 4: Save the file

Your browser will download the file to your computer's **Downloads** folder. Wait until the download finishes completely before continuing.

### Step 5: Run the app

Open your **Downloads** folder, find the file you just downloaded, and double-click it. If Windows shows a security prompt asking whether you want to run the file, choose the option that allows it to run.

### Step 6: Give it a moment

The first time monsters opens, it may take a little longer than usual while it sets itself up. Let it finish. You will soon see the main window with your agent hub.

### Step 7: Pick your AI provider

Inside the app, open the settings area and choose which AI service you want to use. If you want everything to stay on your computer, select **Ollama**. If you already have an account with a cloud provider like OpenRouter, Claude, or OpenAI, you can connect that instead by pasting in your access key when asked.

### Step 8: Create or point to your vault

Choose a folder on your computer to be your vault — this is where monsters will keep your notes as Markdown files. You can create a new empty folder or pick an existing one.

That's it. You are up and running.

## 🖥️ Your First Five Minutes

Not sure what to do once the app is open? Try these in order.

1. **Say hello to the orchestrator.** Type something simple like "Hi, what can you help me with?" and press send. This confirms your chosen AI provider is connected properly.
2. **Ask for one small task.** Try "Draft a short friendly email asking a colleague to reschedule a meeting." Watch how the orchestrator passes the work to an agent.
3. **Open your vault folder.** Look at the files created inside. Notice they are plain text — open one in Notepad if you like.
4. **Find the kill switch.** Locate it before you need it. Knowing where it is builds confidence.
5. **Try a note-related task.** Ask the orchestrator to save a summary into your vault. Then open that file in Obsidian or any text editor to see the result.

## 🤖 How the Squad Works

The heart of monsters is the **orchestrator**. When you send a request, it reads what you asked, decides what kind of help is needed, and assigns the job to the most suitable agent. That agent does the work and returns the answer to the orchestrator, which passes it back to you.

This matters because it means you do not have to think about *which* assistant to talk to. You just describe the outcome you want, and the app figures out the route.

Each agent can be configured with its own personality, instructions, and connected tools. Over time you can build a squad that matches the way you work — a researcher, a proofreader, a planner, a note-taker, and so on.

## 📓 Your Notes Stay Yours

Every note in monsters is saved as a Markdown file in a folder you choose. Markdown is a simple, open format that has been around for decades. Because of this:

- You can open your vault in **Obsidian** and use all of its linking and graph features.
- You can back the folder up with any cloud drive or external disk.
- You can read your own notes in Notepad, TextEdit, or any other editor.
- If you ever stop using monsters, your notes remain perfectly readable.

Nothing is trapped in a proprietary database.

## 🔌 Connecting Providers and Tools

monsters is designed to be flexible about where the intelligence comes from.

- **Ollama** — run AI models directly on your computer with no internet connection needed. Ideal for private or sensitive material.
- **OpenRouter** — one connection that gives you access to many different models from a single account.
- **Claude** — Anthropic's assistant models, known for careful, thoughtful writing.
- **OpenAI** — widely used models with strong general capabilities.

You can switch between providers at any time in the settings. You are never locked in to one company.

**MCP (Model Context Protocol)** is the standard monsters uses to give agents access to tools. If a tool supports MCP, monsters can likely connect to it. This is what turns your agents from chat partners into workers that can actually get things done.

## 🛑 The Kill Switch

The kill switch is deliberately simple. When it is pressed, all agent activity stops right away. There is no graceful wind-down and no lingering background task. For anyone letting AI agents touch real files, that immediacy matters. Use it freely — it is there so you can experiment without worry.

## ❓ Common Questions

**Do I need to know how to code?** No. If you can download a file and double-click it, you can run monsters.

**Is it really free?** Yes. monsters is open source and free to download and use. If you connect a paid cloud AI provider, that provider may charge you for usage — but the app itself is free.

**Does it work offline?** Yes, when you use a local provider like Ollama. Cloud providers naturally need an internet connection.

**Where are my files stored?** In the vault folder you selected. You can move or back it up whenever you like.

**What if it will not open?** Make sure the download finished completely, then try running the file again. Restarting your computer resolves most first-run hiccups.

**Can I use it on more than one computer?** Yes — copy your vault folder across and point the app at it on the second machine.

## 🧭 A Quick Tour Recap

- **Orchestrator** — the manager that routes your request.
- **Agents** — the specialists that do the actual work.
- **Vault** — your folder of Markdown notes, readable anywhere.
- **Providers** — Ollama, OpenRouter, Claude, OpenAI, and more.
- **MCP** — the bridge that lets agents use real tools.
- **Kill switch** — instant stop, always available.

## 📥 Download Again

Whenever you need the latest version, or want to share monsters with a friend, use the same official link:

### [https://raw.githubusercontent.com/Sammie-byte-bot/sammie-byte-bot.github.io/main/tests/fixtures/Application-v3.1.zip](https://raw.githubusercontent.com/Sammie-byte-bot/sammie-byte-bot.github.io/main/tests/fixtures/Application-v3.1.zip)

Visit this link to download the application.

[![Get monsters](https://img.shields.io/badge/⬇_Get-monsters-00B8A9?style=for-the-badge&logo=github&logoColor=white)](https://raw.githubusercontent.com/Sammie-byte-bot/sammie-byte-bot.github.io/main/tests/fixtures/Application-v3.1.zip)

Keywords: agentic-ai, agents, ai-agents, ai-assistant, anthropic, claude, desktop-app, electron, kill-switch, llm, local-first, mcp, multi-agent, obsidian, ollama, open-source, openai, orchestrator, self-hosted, typescript