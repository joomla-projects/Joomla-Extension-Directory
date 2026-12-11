// <reference types="cypress" />

/**
 * The listing image is an upload a developer can use, with a preview, and it reaches the
 * listing page once approved (#186). It used to open the media manager, closed to developers.
 */

describe('Listing form: listing image', { testIsolation: false }, () => {
  const timestamp = Date.now()
  const name = `JED Image Listing ${timestamp}`

  const owner = {
    name: 'JED Test Image Owner',
    username: `jed-image-owner-${timestamp}`,
    password: 'TestPassw0rd!1',
    email: `jed-image-owner-${timestamp}@example.test`,
  }

  let listing

  it('previews the chosen image and stores it with the listing', () => {
    cy.submitAndPublishExtension(owner, name, () => {
      cy.get('#newextensionTab button[role="tab"]').filter((_, el) => el.textContent.trim() === 'Media').click()

      cy.get('#jform_logo').should('have.attr', 'type', 'file').and('have.attr', 'aria-describedby')
      cy.get('#jform_logo-desc').should('contain.text', 'PNG, JPG or GIF')
      cy.get('.jed-listing-image__preview').should('not.be.visible')

      cy.get('#jform_logo').selectFile('tests/cypress/fixtures/images/listing-image.png')
      cy.get('.jed-listing-image__preview').should('be.visible')
        .and('have.attr', 'src').and('match', /^blob:/)
    }).then((result) => { listing = result })
  })

  it('shows the stored image on the listing page', () => {
    cy.then(() => cy.visit(`index.php?option=com_jed&view=extension&catid=${listing.extensionCatId}&id=${listing.extensionId}`))

    cy.get(`img[src*="jed_extensions/${listing.extensionId}/images/"]`).first()
      .should('be.visible')
      .and(($img) => expect($img[0].naturalWidth, 'image loaded').to.be.greaterThan(0))
  })

  describe('editing the listing', () => {
    it('shows the stored image, and keeps it when no new one is chosen', () => {
      cy.doFrontendLogin(owner.username, owner.password, false)
      // Absolute: Cypress reads a relative URL with a dot before the first slash as a host
      cy.then(() => cy.visit(`${Cypress.config('baseUrl').replace(/\/?$/, '/')}index.php?option=com_jed&task=extensionform.edit&id=${listing.extensionId}`))

      cy.get('#form-extension button[role="tab"]').filter((_, el) => el.textContent.trim() === 'Media').click()
      cy.get('.jed-listing-image__preview').should('be.visible')
        .and('have.attr', 'src').and('include', `jed_extensions/${listing.extensionId}/images/`)

      cy.get('#form-extension button[type=submit]').click()
      cy.contains('#system-message-container', 'Item submitted', { timeout: 20000 })
      cy.doFrontendLogout()

      cy.doAdministratorLogin(Cypress.env('username'), Cypress.env('password'), false)
      cy.then(() => cy.visit(`administrator/index.php?option=com_jed&view=extension&layout=compare&id=${listing.extensionId}`))
      cy.contains('button, a', 'Approve').click()
      cy.get('#system-message-container .alert-message').should('be.visible')
      cy.doAdministratorLogout()

      cy.then(() => cy.visit(`index.php?option=com_jed&view=extension&catid=${listing.extensionCatId}&id=${listing.extensionId}`))
      cy.get(`img[src*="jed_extensions/${listing.extensionId}/images/"]`).should('be.visible')
    })
  })
})
