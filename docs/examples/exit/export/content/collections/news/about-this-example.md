---
___id: 3f5a7c9e1b3d5f7a9c1e3b5d7f9a1c3e
title: About this example
slug: about-this-example
status: published
author: Studio
category: Announcement
excerpt: An undated entry — the filename carries no date prefix. It still gets a route.
tags: example
---
This entry's filename (`welcome.md`) carries no date prefix. It is still a
published entry, and it still gets a route: `/news/about-this-example/`.

That is not an accident of the export. The route inventory is the router's
own read path — the presence of an entry's base file is what contributes its
default locale, dated or undated. A frozen site carries every published route
the installation serves, nothing fewer.