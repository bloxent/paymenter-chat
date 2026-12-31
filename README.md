# Chat for Paymenter

Customers talk to you from every page of your shop. Your own pages answer first, then a person of your team, who sees cart, bills and servers beside the talk. Nobody there? Then it becomes a ticket, and nothing is lost. By Bloxent, part of Zrzur.

<!-- cover -->
![Chat for Paymenter: talk to your customers, with their cart beside you](art/cover.png)
<!-- /cover -->

**For customers**

- **From every page.** The talk goes along from page to page, and is there again tomorrow. Pictures and files go in as well.
- **An answer at once.** With our extension [Answers](https://github.com/bloxent/paymenter-answers), your help pages and products answer first and name the page it is from. One press brings a person.
- **Honest about who is there.** *We are here* only stands there when somebody of you really is. Otherwise it says when you usually are.
- **Nothing is lost.** Nobody there, or no wish to wait: people with an account get a ticket with the whole talk in it. Others leave a message, and the answer comes by email with a link back into the talk.
- They see their place in line, when somebody writes, and when it was read. At the end one question: did that help you?
- Seven languages, from right to left too, light and dark, phone and desktop, in the design of your shop.

**For your team**

- **A cart put together for them.** Choose products, plan and options in the talk. The customer puts it into their cart with one press. If something is missing that only they know, such as a name for the server, it opens the page of the product with everything else filled in.
- **What you need to know, beside it.** The page they look at right now, what is in their cart, open bills, services, tickets and earlier talks. Only what your role may see anyway.
- **You hear it.** On every page of the admin area a sound says that somebody waits. One switch says whether you are here.
- Notes only your team reads, giving a talk to somebody else, phrases with `/`, what your own pages say about the question, a ticket with one press, blocking, and a search through all talks.
- **Greetings.** A small hint after some seconds on the pages you choose, once for each visitor, and only when somebody of you is here.
- **Numbers.** How long people wait for the first answer, how often it helped, and in which hours nobody was there.

<!-- pictures -->
## In pictures

### On every page, and it stays

The talk goes along from page to page. A cart somebody put together lies in the cart with one press.

![The shop with the chat open: a question, the answer of the team and a cart put together](art/talk.webp)

### What you need to know, beside it

Who waits stands on top. Beside the talk: the page they look at, their cart, bills, services and tickets.

![The page of the team with the list, a talk and the facts about the customer](art/team.webp)

### Fill the cart for them

Choose product, plan and options in the talk. The price is always the one of now.

![Somebody of the team puts a cart together inside the talk](art/cart.webp)

### When it is worth being here

How long people wait, how often it helped, and the hours in which nobody answered.

![Bars for the hours of the day, answered and not answered](art/numbers.webp)

### A hint at the right moment

For example in the cart, and only when somebody of you is here. Everybody sees it once.

![The list of greetings with page and time](art/greetings.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The same page on a phone">

<!-- /pictures -->

## Put it in

<!-- way -->
The short way is one press on our page [Bloxent](https://github.com/bloxent/paymenter-bloxent), or `blx shop install chat` on the command line. By hand:
<!-- /way -->

1. Upload the file under *Extensions*, or unpack it into `extensions/Others/BloxentChat`.
2. Turn on **Chat**. The key stands at the bottom of every page of the shop.
3. Open **Chat** in the admin area and press *You are away*, so that it says *You are here*. As long as you have the admin area open, visitors can reach you.
4. Helpers need the rights *Read the chat* and *Answer in the chat* in their role.

Tried with Paymenter 1.6.3, with a visitor and a helper in two real browsers.

## Good to know

- It asks your shop every two to three seconds while the window is open, and every twenty seconds when it is closed and a talk goes on. Who never opens it costs nothing. No other service is needed, and nothing leaves your shop.
- An answer therefore comes after up to three seconds, not in the same moment.
- For somebody without an account the talk belongs to the browser it began in. When they sign in, it goes on in their account.
- Files may be pictures, PDF, text and logs, up to 5 MB from customers. Only the two sides of a talk can open them. You decide who may send some.
- The clock of Paymenter has to run, as it does for renewals. It makes a ticket for those who left while they were waiting, and deletes finished talks after the days you set.
- Not tried with more than a few people at the same time.
- With [Guard](https://github.com/bloxent/paymenter-guard) the talks are part of what people can download about themselves, and are deleted with their account. With [Bridge](https://github.com/bloxent/paymenter-bridge) services carry the names of their servers.

## Test it

`tests/run.sh <container>` runs all checks in a local Paymenter and undoes everything. Never on a shop with customers.
