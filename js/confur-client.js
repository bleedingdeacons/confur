/**
 * One answer form per answer page, across tabs.
 *
 * The confirmation email's link opens the page in a new tab, and a group
 * clicking it again would get a second copy of the form. Two copies share
 * the unsaved answers in localStorage and each saves over the other. So a
 * page that finds its form already open elsewhere closes itself, and the
 * tab that has the form asks to be brought to the front.
 *
 * Nothing can stop the mail client opening the tab, and a page can only
 * *ask* to be focused: browsers usually ignore window.focus() from a
 * background tab. So the tab with the form also flashes its title until it
 * has focus again, which shows in the tab strip whatever the browser does.
 *
 * Tabs find each other on a BroadcastChannel named for the page. A tab that
 * shows the form answers "open?" with "open"; a tab still deciding stays
 * quiet, so two tabs loading at the same moment can both show the form,
 * which is no worse than before. Without BroadcastChannel the form shows as
 * it always did.
 *
 * The notice is not final. The tab with the form says "closed" when it
 * leaves the page (navigated away, closed, or put in the back/forward
 * cache), and a tab showing the notice asks again then, and whenever it is
 * looked at again; once nothing answers it reloads and shows the form. A
 * tab brought back from the back/forward cache asks too, and steps aside if
 * another tab took the form while it was away.
 */
const confurAnswerTabs = (pageName) => {
    const channel = 'BroadcastChannel' in window ? new BroadcastChannel(`confur-answers:${pageName}`) : null;
    let showing = false;

    // Flash the tab's own title, blinking it off and on, until this tab is
    // looked at. "Off" is U+2800, a blank character: browsers show the
    // address for an empty or whitespace-only title, which would not read as
    // the same tab blinking.
    let flashing = null;
    const callAttention = () => {
        window.focus();

        if (document.hasFocus() || flashing) {
            return;
        }

        const title = document.title;
        let on = false;
        flashing = setInterval(() => {
            on = !on;
            document.title = on ? '⠀' : title;
        }, 1000);

        const stop = () => {
            clearInterval(flashing);
            flashing = null;
            document.title = title;
            window.removeEventListener('focus', stop);
        };
        window.addEventListener('focus', stop);
    };

    if (channel) {
        channel.addEventListener('message', (event) => {
            if (showing && event.data && event.data.type === 'open?') {
                channel.postMessage({ type: 'open' });
                callAttention();
            }
        });

        // Leaving the page, for good or into the back/forward cache: either
        // way this tab can no longer answer, so the tabs waiting on it should
        // ask again.
        window.addEventListener('pagehide', () => {
            if (showing) {
                channel.postMessage({ type: 'closed' });
            }
        });
    }

    // Resolves true when another tab already shows this page's form.
    const isOpenElsewhere = () => new Promise((resolve) => {
        if (!channel) {
            resolve(false);
            return;
        }

        const finish = (open) => {
            clearTimeout(timer);
            channel.removeEventListener('message', listen);
            resolve(open);
        };
        const listen = (event) => {
            if (event.data && event.data.type === 'open') {
                finish(true);
            }
        };
        const timer = setTimeout(() => finish(false), 500);

        channel.addEventListener('message', listen);
        channel.postMessage({ type: 'open?' });
    });

    return {
        isOpenElsewhere,

        // This tab now shows the form, so it answers the tabs opened after it.
        // Brought back from the back/forward cache, it asks first: another
        // tab may have taken the form meanwhile, and two must not save over
        // each other, so this one reloads and shows the notice instead.
        showing: () => {
            showing = true;

            window.addEventListener('pageshow', async (event) => {
                if (!event.persisted || !channel) {
                    return;
                }
                showing = false;
                if (await isOpenElsewhere()) {
                    window.location.reload();
                    return;
                }
                showing = true;
            });
        },

        // This tab shows the notice. Ask again when the tab with the form
        // says it has gone, and whenever this tab is looked at again (a tab
        // that crashed or was killed says nothing); once nothing answers,
        // call free(), which reloads to show the form.
        waitUntilFree: (free) => {
            if (!channel) {
                return;
            }

            let asking = false;
            const askAgain = async () => {
                if (asking) {
                    return;
                }
                asking = true;
                const open = await isOpenElsewhere();
                asking = false;
                if (!open) {
                    free();
                }
            };

            channel.addEventListener('message', (event) => {
                if (event.data && event.data.type === 'closed') {
                    askAgain();
                }
            });
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'visible') {
                    askAgain();
                }
            });
            window.addEventListener('focus', askAgain);
        },
    };
};

document.addEventListener('DOMContentLoaded', () => {

    (async () => {

        // Set by AssetService: this page's slug and its REST endpoints.
        const config = window.confurAnswerPage || {};

        const pageName = config.slug || window.location.pathname.split('/').filter(segment => segment).pop();

        const localStorageName = pageName;

        const main = document.getElementById('main-content');

        // Already open in another tab: close this one, and the other comes
        // forward. A tab the email link opened may close itself; one that
        // will not (opened some other way) says where the answers are.
        const tabs = confurAnswerTabs(pageName);

        // Nothing may be typed while the other tabs are asked: the form is
        // rebuilt from its markup just below, which would drop it. Fields
        // already read-only stay so. readOnly reflects to the markup, so it
        // is put back before the rebuild.
        const answerFields = Array.from(main.querySelectorAll('textarea[id^="c"]')).filter(field => !field.readOnly);
        answerFields.forEach(field => { field.readOnly = true; });
        const openElsewhere = await tabs.isOpenElsewhere();
        answerFields.forEach(field => { field.readOnly = false; });

        if (openElsewhere) {
            window.close();

            const notice = document.createElement('div');
            notice.id = 'confur-tab-notice';
            notice.style.cssText = 'max-width: 640px; margin: 40px auto; padding: 24px; border-left: 4px solid #3498db; background: #e8f4fd; border-radius: 4px; color: #2c3e50;';
            notice.textContent = 'These answers are already open in another tab or window: look for the one whose name is flashing. Please carry on there, and close this one.';
            main.replaceChildren(notice);

            // When the other tab goes, this one takes over.
            tabs.waitUntilFree(() => window.location.reload());
            return;
        }

        main.innerHTML =
            '<form id="answer-form">' + main.innerHTML + '</form>';

        const form = document.getElementById('answer-form');

        // While the registration is Not Started the page opens not started,
        // so a group can share the sheet before anyone writes on it: every
        // answer box is hidden, and the save buttons are disabled, until
        // Start is pressed. Pressing it saves the registration as a Draft, so
        // once started it opens started on every visit and device. The boxes
        // are held hidden while the state loads.
        //
        // [control] carries a Start button, hidden until the state says Not
        // Started; a [start_answers] button may add another anywhere on the
        // page. Any of them starts the sheet. A page with neither (no
        // [control]) is started from the outset.
        const startButtons = Array.from(document.querySelectorAll('.start-answers'));
        const isControlStart = (button) => button.dataset.confurStart === 'control';
        let started = startButtons.length === 0;
        const answerBoxes = () => Array.from(form.querySelectorAll('textarea[id^="c"]'));

        // A box not yet open for answers is hidden, with its "Answer n.m"
        // label, rather than disabled: the questions and the notes under them
        // stay to read, and the boxes come back at their usual size and look
        // (the theme's) when the sheet is started.
        const answerParts = (box) => [box, ...form.querySelectorAll(`label[for="${box.id}"]`)];
        const hideBox = (box) => {
            answerParts(box).forEach(part => { part.style.display = 'none'; });
        };
        const showBox = (box) => {
            answerParts(box).forEach(part => { part.style.display = ''; });
        };

        // Notes: a box under each answer for whoever is at this browser to
        // jot down thoughts on the question. They live in this browser's
        // localStorage only. The boxes have no name, so a save never sends
        // them, and they stay open while the answers are hidden: reading
        // the sheet and making notes before Start is the point of sharing
        // it Not Started.
        const notesStorageName = `${localStorageName}:notes`;
        const readNotes = () => {
            try {
                return JSON.parse(localStorage.getItem(notesStorageName)) || {};
            } catch (error) {
                return {};
            }
        };
        const noteBoxes = Array.from(form.querySelectorAll('textarea[data-confur-note]'));
        const savedNotes = readNotes();
        noteBoxes.forEach(box => {
            const question = box.dataset.confurNote;
            box.value = typeof savedNotes[question] === 'string' ? savedNotes[question] : '';
            box.addEventListener('input', () => {
                const notes = readNotes();
                if (box.value.trim() === '') {
                    delete notes[question];
                } else {
                    notes[question] = box.value;
                }
                try {
                    if (Object.keys(notes).length === 0) {
                        localStorage.removeItem(notesStorageName);
                    } else {
                        localStorage.setItem(notesStorageName, JSON.stringify(notes));
                    }
                } catch (error) {
                    console.warn('Could not keep the notes in this browser:', error);
                }
            });
        });

        if (!started) {
            answerBoxes().forEach(hideBox);
        }

        const showStartButtons = () => {
            startButtons.filter(isControlStart).forEach(button => { button.style.display = ''; });
        };

        // [control]'s Start goes away once started; a [start_answers] button
        // stays, disabled, so the page does not jump.
        const openForTyping = () => {
            started = true;
            startButtons.forEach(button => {
                if (isControlStart(button)) {
                    button.style.display = 'none';
                } else {
                    button.disabled = true;
                }
            });
            answerBoxes().forEach(showBox);
        };

        // A cancelled registration takes no answers (the server refuses them
        // too), so its sheet stays closed: no answer boxes, [progress_table]
        // or [days_remaining], and a notice in place of [control].
        const closeCancelled = () => {
            started = false;
            answerBoxes().forEach(hideBox);
            startButtons.forEach(button => { button.style.display = 'none'; });
            form.querySelectorAll('.confur-progress, .confur-days-remaining').forEach(part => {
                part.style.display = 'none';
            });
            form.querySelectorAll('.confur-control').forEach(control => {
                const notice = document.createElement('div');
                notice.className = 'confur-cancelled-notice';
                notice.style.cssText = 'margin: 0 0 12px; padding: 12px 16px; border-left: 4px solid #c0392b; background: #fdecea; border-radius: 4px; color: #2c3e50;';
                notice.textContent = 'This registration has been cancelled.';
                control.before(notice);
                control.style.display = 'none';
            });
        };

        const topSubmitButton = document.getElementById('topSubmit');
        const topFinish = document.getElementById('topFinish');
        const topDirtyIndicator = document.getElementById('topDirty');
        const topSaveTime = document.getElementById('topSaveTime');
        const topSaveState = document.getElementById('topSaveState');
        // const bottomSubmitButton = document.getElementById('bottomSubmit');
        //const bottomDirtyIndicator = document.getElementById('bottomDirty');
        //const bottomFinish = document.getElementById('bottomFinish');

        let isDirty = false; // Variable to hold the dirty state
        let state = "Draft";
        let stateKnown = false; // Whether the server said what state it is in
        let updated ="N/A";

        // Create progress indicator element
        const progressIndicator = document.createElement('div');
        progressIndicator.id = 'progress-indicator';
        progressIndicator.style.cssText = `
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 9999;
            justify-content: center;
            align-items: center;
        `;
        progressIndicator.innerHTML = `
            <div style="background: white; padding: 30px; border-radius: 8px; text-align: center; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);">
                <div style="border: 4px solid #f3f3f3; border-top: 4px solid #3498db; border-radius: 50%; width: 50px; height: 50px; animation: spin 1s linear infinite; margin: 0 auto 15px;"></div>
                <div id="progress-text" style="font-size: 16px; color: #333;">Loading...</div>
            </div>
        `;
        document.body.appendChild(progressIndicator);

        // Add CSS animation for spinner
        const style = document.createElement('style');
        style.textContent = `
            @keyframes spin {
                0% { transform: rotate(0deg); }
                100% { transform: rotate(360deg); }
            }
        `;
        document.head.appendChild(style);

        // Helper functions to show/hide progress
        const showProgress = (message = 'Loading...') => {
            const progressText = document.getElementById('progress-text');
            if (progressText) {
                progressText.textContent = message;
            }
            progressIndicator.style.display = 'flex';
        };

        const hideProgress = () => {
            progressIndicator.style.display = 'none';
        };

        // Show progress while fetching initial status
        showProgress('Loading...');

        try {
            const response = await fetch(config.statusUrl);
            if (response.ok) {
                const data = await response.json();
                console.log(data);
                if (data) {
                    state = data.state;
                    stateKnown = true;
                    updated = data.updated;
                    console.log(`Fetched state from server: ${state} ${updated}`);
                }
            } else {
                console.warn('Could not fetch initial state. Defaulting to Draft.');
            }
        } catch (error) {
            console.warn('Fetch error, defaulting to Draft:', error);
        } finally {
            hideProgress();
        }

        // Started already, here or on another device. A state that could not
        // be read leaves the sheet not started: pressing Start asks again.
        if (state === 'Cancelled') {
            closeCancelled();
        } else if (!started) {
            if (stateKnown && state !== 'Not Started') {
                openForTyping();
            } else {
                showStartButtons();
            }
        }


        // Collect all textarea pairs and group them by their "c<number>" prefix
        const textareas = Array.from(document.querySelectorAll('textarea[id^="c"]')).reduce((groups, visible) => {
            const groupMatch = visible.id.match(/^c(\d+)_/);
            if (groupMatch) {
                const groupId = groupMatch[1];
                const hidden = document.getElementById(`e_${visible.id}`);
                if (!groups[groupId]) {
                    groups[groupId] = { statusElement: document.getElementById(`s_c${groupId}`), textareas: [] };
                }
                groups[groupId].textareas.push({ visible, hidden });
            }
            return groups;
        }, {});

        // Populate form with localStorage data (if available)
        const savedValues = JSON.parse(localStorage.getItem(localStorageName)) || {};
        Object.values(textareas).forEach(group => {
            group.textareas.forEach(({ visible, hidden }) => {
                const savedValue = savedValues[visible.id] || null;
                if (savedValue !== null) {
                    visible.value = savedValue;
                    if (visible.value !== hidden.value) {
                        isDirty = true; // Mark form as dirty if recovered values differ
                    }
                }
            });
        });

        const updateState = () => {

            document.getElementById('topSaveTime').textContent = updated;
            document.getElementById('topSaveState').textContent = state;

        }

        // Update group statuses
        const updateGroupStatuses = () => {
            Object.values(textareas).forEach(group => {
                const total = group.textareas.length;
                const completed = group.textareas.filter(({ visible }) => visible.value.trim() !== '').length;
                const percentage = Math.floor((completed / total) * 100);

                if (percentage === 100) {
                    group.statusElement.textContent = 'Completed';
                } else if (percentage > 0) {
                    group.statusElement.textContent = `${percentage}% Complete`;

                } else {
                    group.statusElement.textContent = 'Not Started';

                }
            });
        };

        // Update submit button and dirty indicators
        const updateDirtyIndicators = () => {
            if (state === 'Cancelled') {
                topDirty.style.display = 'none';
                //bottomDirty.style.display = 'none';
                //bottomSubmit.disabled = true;
                topSubmit.disabled = true;
            } else {
                topDirty.style.display = isDirty ? 'block' : 'none';
                //bottomDirty.style.display = isDirty ? 'block' : 'none';
                //bottomSubmit.disabled = !isDirty;
                topSubmit.disabled = !isDirty;
            }

            // Nothing is saved before the sheet is started.
            if (!started) {
                topSubmit.disabled = true;
            }
        };

        // Enable/disable finish buttons
        const updateFinishButtons = () => {
            const allCompleted = Object.values(textareas).every((group) =>
                group.textareas.every(({ visible }) => visible.value.trim() !== '')
            );

            if (state === 'Cancelled') {
                topFinish.disabled = true;
                //bottomFinish.disabled = true;
                topSubmit.disabled = true;
                //bottomSubmit.disabled = true;
                Object.values(textareas).forEach((group) => {
                    group.textareas.forEach(({ visible }) => {
                        visible.readOnly = true;
                    });
                });
            } else if (state === 'Complete' && isDirty) {
                topFinish.disabled = true;
                //bottomFinish.disabled = true;
                topSubmit.disabled = false;
                //bottomSubmit.disabled = false;
            } else if (state === 'Complete' && allCompleted) {
                topFinish.disabled = true;
                //bottomFinish.disabled = true;
            } else if (allCompleted) {
                topFinish.disabled = false;
                //bottomFinish.disabled = false;
            } else {
                topFinish.disabled = true;
                //bottomFinish.disabled = true;
            }

            // Nothing is saved before the sheet is started.
            if (!started) {
                topFinish.disabled = true;
            }
        };

        // Check for dirty state and update group statuses
        Object.values(textareas).forEach(group => {
            group.textareas.forEach(({ visible, hidden }) => {
                visible.addEventListener('input', () => {
                    isDirty = Object.values(textareas).some(group =>
                        group.textareas.some(({ visible, hidden }) => visible.value !== hidden.value)
                    );
                    updateDirtyIndicators();
                    updateGroupStatuses();
                    updateFinishButtons();
                    updateState();

                    // Save changes to localStorage in real-time
                    const formData = {};
                    Object.values(textareas).forEach(group => {
                        group.textareas.forEach(({ visible }) => {
                            formData[visible.id] = visible.value;

                        });
                    });
                    localStorage.setItem(localStorageName, JSON.stringify(formData));
                });
            });
        });

        // Save to the REST endpoint: the requested state and every answer
        // field (cN_aM) on the page. A refusal from the server (a cancelled
        // registration, say) rejects with the server's own message.
        const saveAnswers = async (requestedState) => {
            const answers = {};
            for (const [name, value] of new FormData(form).entries()) {
                if (/^c\d+_a\d+$/.test(name)) {
                    answers[name] = value;
                }
            }

            const response = await fetch(config.saveUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ state: requestedState, answers }),
            });

            // An error response may not be JSON; read what we can from it.
            // A success must be: a proxy or login page answering 200 with
            // HTML is not a save, and treating it as one would clear the
            // group's local copy of answers the server never received.
            const body = await response.json().catch(() => null);

            if (!response.ok) {
                const error = new Error('Form submission failed');
                error.serverMessage = body && body.message;
                throw error;
            }

            if (!body || typeof body.state !== 'string') {
                throw new Error('The server did not confirm the save');
            }

            return body;
        };

        const handleSubmit = (event) => {
            showProgress('Saving...');
            const button = event.target;
            saveAnswers(button.value)
                .then(responseData => {

                    console.log('Answers submitted successfully:', responseData);

                    // Reset dirty flags and update hidden textareas
                    Object.values(textareas).forEach(group => {
                        group.textareas.forEach(({ visible, hidden }) => {
                            hidden.value = visible.value; // Update hidden textarea
                        });
                    });

                    state = responseData.state;
                    updated = responseData.updated;

                    // The server keeps an incomplete set as a draft even when
                    // Complete was asked for; say why rather than silently
                    // showing Draft.
                    if (button.value !== state && responseData.message) {
                        alert(responseData.message);
                    }

                    // Reset dirty state
                    isDirty = false;
                    updateDirtyIndicators();
                    updateFinishButtons();
                    updateState();

                    // Clear localStorage
                    localStorage.removeItem(localStorageName);

                    // Hide progress indicator
                    hideProgress();

                    // Update save time indicators
                    //document.getElementById('topSaveTime').innerHTML = responseData.data.updated;
                    //document.getElementById('bottomSaveTime').innerHTML = savedAt;

                })
                .catch(error => {
                    hideProgress();
                    console.error('Error submitting form:', error);
                    alert(error.serverMessage || 'Failed to Save Answers. Please try again! Contact Support');
                });
        };


        topSubmitButton.addEventListener('click', handleSubmit);
        topFinish.addEventListener('click', handleSubmit);

        // Only the person the group nominated should start the sheet and
        // type its answers. Start asks first; No is the default (it has the
        // focus, and Escape answers No), and No leaves the sheet as it was.
        const askNominated = () => new Promise((resolve) => {
            const question = "Are you the nominated person adding your group's responses?";
            const dialog = document.createElement('dialog');

            if (typeof dialog.showModal !== 'function') {
                resolve(window.confirm(question));
                return;
            }

            dialog.id = 'confur-nominated';
            dialog.style.cssText = 'max-width: 480px; padding: 24px; border: none; border-radius: 8px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.25); color: #2c3e50;';

            const text = document.createElement('p');
            text.textContent = question;
            text.style.cssText = 'margin: 0 0 20px;';

            const buttons = document.createElement('div');
            buttons.style.cssText = 'display: flex; gap: 12px; justify-content: flex-end;';

            const yes = document.createElement('button');
            yes.type = 'button';
            yes.className = 'submit';
            yes.textContent = 'Yes';

            const no = document.createElement('button');
            no.type = 'button';
            no.className = 'submit';
            no.textContent = 'No';

            let answer = false;
            yes.addEventListener('click', () => { answer = true; dialog.close(); });
            no.addEventListener('click', () => { dialog.close(); });
            dialog.addEventListener('close', () => {
                dialog.remove();
                resolve(answer);
            });

            buttons.append(yes, no);
            dialog.append(text, buttons);
            document.body.appendChild(dialog);
            dialog.showModal();
            no.focus();
        });

        // Start saves the registration as started (Not Started becomes
        // Draft), then opens the boxes for typing. If the server refuses (a
        // cancelled registration, say) the sheet stays as it was and the
        // group is told why.
        const startAnswers = async () => {
            if (started || !(await askNominated())) {
                return;
            }

            showProgress('Starting...');

            try {
                const response = await fetch(config.startUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: '{}',
                });
                const body = await response.json().catch(() => null);

                if (!response.ok || !body || typeof body.state !== 'string') {
                    const error = new Error('Starting failed');
                    error.serverMessage = body && body.message;
                    throw error;
                }

                state = body.state;
                updated = body.updated;
            } catch (error) {
                hideProgress();
                console.error('Error starting answers:', error);
                alert(error.serverMessage || 'Failed to Start. Please try again! Contact Support');
                return;
            }

            hideProgress();
            openForTyping();
            updateDirtyIndicators();
            updateFinishButtons();
            updateState();
        };

        startButtons.forEach(button => button.addEventListener('click', startAnswers));
        //bottomSubmitButton.addEventListener('click', handleSubmit);
        //bottomFinish.addEventListener('click', handleSubmit);

        // Save current values to localStorage when the page is about to unload
        window.addEventListener('beforeunload', (event) => {
            // Nothing on a cancelled sheet can be saved, so nothing is lost.
            if (isDirty && state !== 'Cancelled') {
                const formData = {};
                Object.values(textareas).forEach(group => {
                    group.textareas.forEach(({ visible }) => {
                        formData[visible.id] = visible.value;
                    });
                });
                localStorage.setItem(localStorageName, JSON.stringify(formData));

                event.preventDefault();
                event.returnValue = '';
            }
        });

        // Initialize submit button and dirty indicators
        updateDirtyIndicators();
        updateGroupStatuses();
        updateFinishButtons();
        updateState();

        // Answer the tabs opened after this one (see confurAnswerTabs).
        tabs.showing();
    })();
});